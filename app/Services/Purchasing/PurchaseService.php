<?php

namespace App\Services\Purchasing;

use App\Enums\MovementType;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\PurchaseDraft;
use App\Models\PurchaseItem;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\NumberGenerator;
use App\Services\Stock\StockLedger;
use App\Services\Stock\UnitConverter;
use App\Support\Expiry;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PurchaseService
{
    public function __construct(
        private StockLedger $ledger,
        private UnitConverter $units,
        private NumberGenerator $numbers,
    ) {}

    /**
     * Save a purchase: one batch stock-in per line, plus the "paid now" payment.
     *
     * @param  array{supplier_id: int, supplier_invoice_no?: string|null, purchase_date: string, discount?: float|string|null, paid_amount?: float|string|null, payment_method?: string|null, note?: string|null, invoice_photo_path?: string|null, items: list<array<string, mixed>>}  $data
     */
    public function create(array $data, User $user, ?Purchase $replaces = null): Purchase
    {
        if ($data['items'] === []) {
            throw new InvalidArgumentException(__('Add at least one item.'));
        }

        return DB::transaction(function () use ($data, $user, $replaces) {
            $lines = array_map(fn (array $item) => $this->line($item), $data['items']);
            $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
            $discount = round((float) ($data['discount'] ?? 0), 2);
            $total = round($subtotal - $discount, 2);
            $paid = round((float) ($data['paid_amount'] ?? 0), 2);

            if ($discount < 0 || $discount > $subtotal) {
                throw new InvalidArgumentException(__('Discount cannot be more than the subtotal.'));
            }

            if ($paid < 0 || $paid > $total) {
                throw new InvalidArgumentException(__('Paid amount cannot be more than the total.'));
            }

            $purchase = Purchase::query()->create([
                'purchase_no' => $this->numbers->next('PUR'),
                'supplier_id' => $data['supplier_id'],
                'user_id' => $user->id,
                'supplier_invoice_no' => $data['supplier_invoice_no'] ?? null,
                'purchase_date' => $data['purchase_date'],
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $total,
                'paid_amount' => $paid,
                'invoice_photo_path' => $data['invoice_photo_path'] ?? $replaces?->invoice_photo_path,
                'note' => $data['note'] ?? null,
                'replaces_purchase_id' => $replaces?->id,
            ]);

            foreach ($lines as $line) {
                $batch = $this->ledger->receive($line['medicine'], [
                    'batch_no' => $line['batch_no'],
                    'expiry_date' => $line['expiry_date'],
                    'mfg_date' => $line['mfg_date'],
                    'purchase_price' => $line['unit_cost'],
                    'mrp' => $line['mrp'],
                    'supplier_id' => $data['supplier_id'],
                ], $line['quantity'], MovementType::Purchase, $purchase, null, $user->id);

                PurchaseItem::query()->create([
                    'purchase_id' => $purchase->id,
                    'medicine_id' => $line['medicine']->id,
                    'batch_id' => $batch->id,
                    'batch_no' => $line['batch_no'],
                    'mfg_date' => $line['mfg_date'],
                    'expiry_date' => $line['expiry_date'],
                    'pack_unit' => $line['pack_unit'],
                    'pack_qty' => $line['pack_qty'],
                    'bonus_qty' => $line['bonus_qty'],
                    'quantity' => $line['quantity'],
                    'pack_price' => $line['pack_price'],
                    'unit_cost' => $line['unit_cost'],
                    'mrp' => $line['mrp'],
                    'line_total' => $line['line_total'],
                ]);
            }

            if ($paid > 0) {
                SupplierPayment::query()->create([
                    'supplier_id' => $data['supplier_id'],
                    'purchase_id' => $purchase->id,
                    'user_id' => $user->id,
                    'amount' => $paid,
                    'method' => $data['payment_method'] ?? 'cash',
                    'paid_on' => $data['purchase_date'],
                    'note' => __('Paid with :no', ['no' => $purchase->purchase_no]),
                ]);
            }

            PurchaseDraft::query()->where('user_id', $user->id)->delete();

            activity()->performedOn($purchase)->causedBy($user)
                ->withProperties(['total' => $total, 'items' => count($lines)])->log('purchase.created');

            return $purchase;
        });
    }

    /**
     * Void a purchase by reversing every stock-in. Fails if the stock was already sold.
     */
    public function void(Purchase $purchase, User $user, string $reason): void
    {
        if ($purchase->isVoided()) {
            throw new InvalidArgumentException(__('This purchase is already voided.'));
        }

        DB::transaction(function () use ($purchase, $user, $reason) {
            $purchase->load('items');

            foreach ($purchase->items as $item) {
                $this->ledger->move($item->batch_id, MovementType::PurchaseVoid, -$item->quantity, $purchase, $reason, $user->id);
            }

            $purchase->forceFill([
                'status' => 'voided',
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => $reason,
            ])->save();

            activity()->performedOn($purchase)->causedBy($user)->withProperties(['reason' => $reason])->log('purchase.voided');
        });
    }

    /**
     * Owner edit: reverse the old purchase and save the corrected one in one transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function replace(Purchase $old, array $data, User $user): Purchase
    {
        return DB::transaction(function () use ($old, $data, $user) {
            $this->void($old, $user, __('Edited (replaced by a corrected entry)'));

            return $this->create($data, $user, $old);
        });
    }

    /**
     * Compute one purchase line.
     *
     * @param  array<string, mixed>  $item
     * @return array{medicine: Medicine, batch_no: string, expiry_date: string, mfg_date: string|null, pack_unit: string, pack_qty: int, bonus_qty: int, quantity: int, pack_price: float, unit_cost: float, mrp: float, line_total: float}
     */
    public function line(array $item): array
    {
        $medicine = Medicine::query()->findOrFail($item['medicine_id']);
        $expiry = Expiry::parse($item['expiry'] ?? null)
            ?? throw new InvalidArgumentException(__('Invalid expiry for :name.', ['name' => $medicine->brand_name]));

        if (Expiry::isPast($expiry)) {
            throw new InvalidArgumentException(__(':name: expiry is in the past.', ['name' => $medicine->brand_name]));
        }

        $piecesPerPack = $this->units->piecesPer($medicine, (string) $item['pack_unit']);
        $packQty = (int) $item['pack_qty'];
        $bonus = (int) ($item['bonus_qty'] ?? 0);
        $quantity = $packQty * $piecesPerPack + $bonus;

        if ($quantity <= 0) {
            throw new InvalidArgumentException(__('Quantity must be more than zero.'));
        }

        $packPrice = round((float) $item['pack_price'], 2);
        $lineTotal = round($packPrice * $packQty, 2);
        $mfg = filled($item['mfg_date'] ?? null) ? Expiry::parse((string) $item['mfg_date'])?->startOfMonth()->toDateString() : null;

        return [
            'medicine' => $medicine,
            'batch_no' => strtoupper(trim((string) $item['batch_no'])),
            'expiry_date' => $expiry->toDateString(),
            'mfg_date' => $mfg,
            'pack_unit' => (string) $item['pack_unit'],
            'pack_qty' => $packQty,
            'bonus_qty' => $bonus,
            'quantity' => $quantity,
            'pack_price' => $packPrice,
            'unit_cost' => round($lineTotal / $quantity, 2),
            'mrp' => round((float) $item['mrp'] / $piecesPerPack, 2),
            'line_total' => $lineTotal,
        ];
    }

    /**
     * Values from the medicine's previous purchase, to pre-fill a new row.
     *
     * @return array<string, mixed>|null
     */
    public function lastValues(Medicine $medicine): ?array
    {
        $last = PurchaseItem::query()->where('medicine_id', $medicine->id)
            ->whereHas('purchase', fn ($q) => $q->where('status', 'completed'))
            ->with('purchase:id,supplier_id')->latest('id')->first();

        if ($last === null) {
            return null;
        }

        try {
            $pieces = $this->units->piecesPer($medicine, $last->pack_unit);
        } catch (InvalidArgumentException) {
            return null;
        }

        return [
            'pack_unit' => $last->pack_unit,
            'pack_price' => $last->pack_price,
            'mrp' => number_format((float) $last->mrp * $pieces, 2, '.', ''),
            'supplier_id' => $last->purchase->supplier_id,
        ];
    }
}
