<?php

namespace App\Services\Sales;

use App\Enums\MovementType;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\NumberGenerator;
use App\Services\SettingsService;
use App\Services\Stock\FefoAllocator;
use App\Services\Stock\StockLedger;
use App\Services\Stock\UnitConverter;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * POS sale: FEFO batch picking, unit conversion, discounts (capped for salesmen),
 * split payments and baki. Prices always come from the batch MRP.
 */
class SaleService
{
    public function __construct(
        private StockLedger $ledger,
        private FefoAllocator $fefo,
        private UnitConverter $units,
        private NumberGenerator $numbers,
        private SettingsService $settings,
    ) {}

    /**
     * @param  array{customer_id?: int|null, items: list<array{medicine_id: int, unit: string, unit_qty: int, batch_id?: int|null, discount_type?: string|null, discount_value?: float|string|null}>, bill_discount_type?: string|null, bill_discount_value?: float|string|null, payments: list<array{method: string, amount: float|string, reference?: string|null}>}  $data
     */
    public function create(array $data, User $user): Sale
    {
        if (($data['items'] ?? []) === []) {
            throw new InvalidArgumentException(__('The bill is empty.'));
        }

        return DB::transaction(function () use ($data, $user) {
            // The sale row comes first so each line can move stock (referencing it)
            // before the next line is allocated: two lines of the same medicine
            // then see the stock the first one left.
            $sale = Sale::query()->create([
                'invoice_no' => $this->numbers->next(config('pharmacy.invoice_prefix', 'INV')),
                'customer_id' => $data['customer_id'] ?? null,
                'user_id' => $user->id,
                'sold_at' => now(),
            ]);

            /** @var list<array{item: SaleItem, net: float}> $saved */
            $saved = [];
            $grossTotal = 0.0;
            $lineDiscountTotal = 0.0;
            $costTotal = 0.0;

            foreach ($data['items'] as $item) {
                $medicine = Medicine::query()->findOrFail($item['medicine_id']);

                if (! $medicine->is_active) {
                    throw new InvalidArgumentException(__(':name is inactive.', ['name' => $medicine->brand_name]));
                }

                $unitQty = (int) $item['unit_qty'];

                if ($unitQty <= 0) {
                    throw new InvalidArgumentException(__('Quantity must be more than zero.'));
                }

                $pieces = $this->units->toPieces($medicine, $item['unit'], $unitQty);
                $allocation = $this->fefo->allocate($medicine, $pieces, $item['batch_id'] ?? null);

                $gross = round(array_sum(array_map(fn ($a) => $a['quantity'] * (float) $a['batch']->mrp, $allocation)), 2);
                $lineDiscount = $this->discount($item['discount_type'] ?? null, (float) ($item['discount_value'] ?? 0), $gross);
                $this->assertDiscountAllowed($user, $lineDiscount, $gross, $medicine->brand_name);

                $saleItem = SaleItem::query()->create([
                    'sale_id' => $sale->id,
                    'medicine_id' => $medicine->id,
                    'unit' => $item['unit'],
                    'unit_qty' => $unitQty,
                    'quantity' => $pieces,
                    'mrp' => round($gross / $pieces, 2),
                    'gross' => $gross,
                    'discount_type' => $lineDiscount > 0 ? ($item['discount_type'] ?? null) : null,
                    'discount_value' => $lineDiscount > 0 ? (float) ($item['discount_value'] ?? 0) : 0,
                    'discount_amount' => $lineDiscount,
                    'line_total' => round($gross - $lineDiscount, 2),
                ]);

                foreach ($allocation as $a) {
                    $this->ledger->move($a['batch'], MovementType::Sale, -$a['quantity'], $sale, null, $user->id);
                    $saleItem->batches()->create([
                        'batch_id' => $a['batch']->id,
                        'quantity' => $a['quantity'],
                        'unit_cost' => $a['batch']->purchase_price,
                    ]);
                    $costTotal += $a['quantity'] * (float) $a['batch']->purchase_price;
                }

                $saved[] = ['item' => $saleItem, 'net' => round($gross - $lineDiscount, 2)];
                $grossTotal += $gross;
                $lineDiscountTotal += $lineDiscount;
            }

            $grossTotal = round($grossTotal, 2);
            $subtotal = round($grossTotal - $lineDiscountTotal, 2);
            $billDiscount = $this->discount($data['bill_discount_type'] ?? null, (float) ($data['bill_discount_value'] ?? 0), $subtotal);
            $discountTotal = round($lineDiscountTotal + $billDiscount, 2);

            $this->assertDiscountAllowed($user, $discountTotal, $grossTotal, null);

            $total = round($subtotal - $billDiscount, 2);
            $payments = $this->payments($data['payments'] ?? [], $total, $data['customer_id'] ?? null);

            // Spread the bill discount over the lines (needed for exact refunds).
            if ($billDiscount > 0) {
                $left = $billDiscount;

                foreach ($saved as $i => $s) {
                    $share = $i === array_key_last($saved)
                        ? $left
                        : ($subtotal > 0 ? round($billDiscount * $s['net'] / $subtotal, 2) : 0);
                    $left = round($left - $share, 2);

                    $s['item']->forceFill([
                        'discount_amount' => round((float) $s['item']->discount_amount + $share, 2),
                        'line_total' => round($s['net'] - $share, 2),
                    ])->save();
                }
            }

            $sale->forceFill([
                'subtotal' => $subtotal,
                'bill_discount_type' => $billDiscount > 0 ? $data['bill_discount_type'] : null,
                'bill_discount_value' => $billDiscount > 0 ? (float) $data['bill_discount_value'] : 0,
                'discount_total' => $discountTotal,
                'total' => $total,
                'paid_amount' => $payments['paid'],
                'change_amount' => $payments['change'],
                'due_amount' => $payments['baki'],
                'cost_total' => round($costTotal, 2),
            ])->save();

            foreach ($payments['rows'] as $row) {
                $sale->payments()->create($row);
            }

            return $sale;
        });
    }

    /**
     * Void a sale (owner): put back every piece not already returned.
     */
    public function void(Sale $sale, User $user, string $reason): void
    {
        if ($sale->isVoided()) {
            throw new InvalidArgumentException(__('This sale is already voided.'));
        }

        if ($sale->returns()->exists()) {
            throw new InvalidArgumentException(__('This sale has returns; void is not allowed. Use a return instead.'));
        }

        DB::transaction(function () use ($sale, $user, $reason) {
            $sale->load('items.batches');

            foreach ($sale->items as $item) {
                foreach ($item->batches as $b) {
                    $this->ledger->move($b->batch_id, MovementType::SaleVoid, $b->quantity, $sale, $reason, $user->id);
                }
            }

            $sale->forceFill([
                'status' => 'voided', 'voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => $reason,
            ])->save();

            activity()->performedOn($sale)->causedBy($user)->withProperties(['reason' => $reason, 'total' => $sale->total])->log('sale.voided');
        });
    }

    private function discount(?string $type, float $value, float $base): float
    {
        if ($value <= 0 || $base <= 0 || $type === null || $type === '') {
            return 0.0;
        }

        $amount = match ($type) {
            'percent' => $base * min($value, 100) / 100,
            'fixed' => $value,
            default => throw new InvalidArgumentException('Unknown discount type.'),
        };

        return round(min($amount, $base), 2);
    }

    private function assertDiscountAllowed(User $user, float $discount, float $gross, ?string $name): void
    {
        if ($user->isOwner() || $discount <= 0 || $gross <= 0) {
            return;
        }

        $max = $this->settings->maxDiscountPercent();

        if ($discount / $gross * 100 > $max + 0.001) {
            throw new InvalidArgumentException($name
                ? __('Discount on :name is above the allowed :max%.', ['name' => $name, 'max' => $max])
                : __('Total discount is above the allowed :max%.', ['max' => $max]));
        }
    }

    /**
     * @param  list<array{method: string, amount: float|string, reference?: string|null}>  $payments
     * @return array{paid: float, change: float, baki: float, rows: list<array{method: string, amount: float, reference: string|null}>}
     */
    private function payments(array $payments, float $total, ?int $customerId): array
    {
        $byMethod = [];

        foreach ($payments as $p) {
            $amount = round((float) $p['amount'], 2);

            if ($amount < 0) {
                throw new InvalidArgumentException(__('Payment amounts cannot be negative.'));
            }

            if ($amount > 0) {
                $byMethod[$p['method']] ??= ['amount' => 0.0, 'reference' => $p['reference'] ?? null];
                $byMethod[$p['method']]['amount'] += $amount;
            }
        }

        $baki = round($byMethod['baki']['amount'] ?? 0, 2);
        $cash = round($byMethod['cash']['amount'] ?? 0, 2);
        $other = round(array_sum(array_map(fn ($m, $v) => in_array($m, ['cash', 'baki'], true) ? 0 : $v['amount'], array_keys($byMethod), $byMethod)), 2);

        if ($baki > 0) {
            if ($customerId === null) {
                throw new InvalidArgumentException(__('Choose a customer for baki.'));
            }

            Customer::query()->findOrFail($customerId);
        }

        if ($other + $baki > $total + 0.001) {
            throw new InvalidArgumentException(__('Card, mobile and baki payments cannot be more than the bill. Only cash can give change.'));
        }

        $received = round($cash + $other + $baki, 2);

        if ($received + 0.001 < $total) {
            throw new InvalidArgumentException(__('Payment is short by :amount.', ['amount' => number_format($total - $received, 2)]));
        }

        $change = round($received - $total, 2);
        $rows = [];

        foreach ($byMethod as $method => $v) {
            $amount = $method === 'cash' ? round($v['amount'] - $change, 2) : round($v['amount'], 2);

            if ($amount > 0) {
                $rows[] = ['method' => $method, 'amount' => $amount, 'reference' => $v['reference']];
            }
        }

        return [
            'paid' => round($total - $baki, 2),
            'change' => $change,
            'baki' => $baki,
            'rows' => $rows,
        ];
    }
}
