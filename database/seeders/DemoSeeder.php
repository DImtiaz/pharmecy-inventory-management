<?php

namespace Database\Seeders;

use App\Enums\DosageForm;
use App\Enums\MovementType;
use App\Enums\Role;
use App\Models\Batch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\MedicineBarcode;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounts\CustomerAccounts;
use App\Services\Accounts\CustomerPaymentService;
use App\Services\Accounts\SupplierAccounts;
use App\Services\Accounts\SupplierPaymentService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Returns\CustomerReturnService;
use App\Services\Returns\SupplierReturnService;
use App\Services\Sales\SaleService;
use App\Services\SettingsService;
use App\Services\Sms\BakiReminderService;
use App\Services\Stock\AdjustmentService;
use App\Services\Stock\StockLedger;
use App\Services\Stock\UnitConverter;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Demo data for "GreenLife Pharmacy", Mirpur (fictional): ~300 medicines with
 * fictional brands and manufacturers, 8 suppliers, 40 customers and ~3 months
 * of purchases, sales, baki, returns and adjustments.
 *
 * Every stock and money change goes through the real services with the clock
 * moved back to the simulated day, so the ledger, numbers and activity log are
 * exactly what the app itself would have produced.
 */
class DemoSeeder extends Seeder
{
    private const DAYS = 90;

    private const MANUFACTURERS = [
        'Meghna Life Sciences', 'Padma Remedies Ltd', 'Jamuna Therapeutics', 'Karnaphuli Labs',
        'Surma Healthcare', 'Teesta Pharmaceuticals', 'Rupsha Biotech', 'Dhaleshwari Pharma',
        'Madhumati Drugs', 'Sitalakshya Healthcare', 'Gorai Laboratories', 'Kushiyara Pharma',
    ];

    private const PREFIXES = [
        'Ace', 'Ami', 'Bexo', 'Cefo', 'Dio', 'Esto', 'Feno', 'Gaba', 'Hista', 'Iso', 'Kalo', 'Lumo', 'Maxi',
        'Neo', 'Osti', 'Pra', 'Quno', 'Roza', 'Sino', 'Tavo', 'Uni', 'Vexo', 'Zeli', 'Nova', 'Opti', 'Rexa',
        'Medi', 'Pulmo', 'Cardo', 'Dermo', 'Floxi', 'Glyco', 'Hepa', 'Jino', 'Lexo', 'Myo', 'Nexi', 'Oro',
    ];

    private const SUFFIXES = ['cin', 'dol', 'pril', 'tin', 'fen', 'zol', 'lex', 'ron', 'vit', 'sone', 'xin', 'ral', 'nex', 'mol', 'tex', 'pan', 'fix', 'zen'];

    private const FIRST_NAMES = [
        'Abdul', 'Mohammad', 'Rahim', 'Karim', 'Jamal', 'Kamal', 'Shafiq', 'Rafiq', 'Habib', 'Nasir', 'Sohel', 'Rubel',
        'Shahin', 'Mizanur', 'Anisur', 'Fatema', 'Ayesha', 'Nasrin', 'Shirin', 'Rokeya', 'Salma', 'Taslima', 'Rina',
        'Morium', 'Sumaiya', 'Jannat', 'Tania', 'Farhana', 'Shapla', 'Laila',
    ];

    private const LAST_NAMES = ['Hossain', 'Rahman', 'Islam', 'Ahmed', 'Uddin', 'Akter', 'Begum', 'Khatun', 'Mia', 'Sarker', 'Chowdhury', 'Talukder', 'Sheikh', 'Molla', 'Khan'];

    private const AREAS = ['Mirpur 1', 'Mirpur 2', 'Mirpur 10', 'Mirpur 11', 'Mirpur 12', 'Pallabi', 'Kazipara', 'Shewrapara', 'Rupnagar', 'Section 6'];

    private User $owner;

    /** Real minute of the day when seeding started (today's sales stop there). */
    private int $nowMinute = 0;

    /** @var list<User> */
    private array $salesmen = [];

    /** @var array<int, float> medicine id => sales weight */
    private array $weights = [];

    /** @var list<int> */
    private array $weightedIds = [];

    /** @var array<int, list<int>> supplier id => manufacturer ids */
    private array $supplierMakers = [];

    /** @var list<Customer> */
    private array $customers = [];

    /** @var list<Customer> */
    private array $bakiCustomers = [];

    public function run(): void
    {
        mt_srand(20260101);
        DB::connection()->disableQueryLog();

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $now = CarbonImmutable::now();
        $this->nowMinute = $now->hour * 60 + $now->minute;
        $today = $now->startOfDay();
        $start = $today->subDays(self::DAYS);

        $this->at($start->setTime(9, 0));
        $this->shopAndUsers();
        $this->catalog();
        $this->suppliersAndCustomers();
        $this->openingStock($today);

        for ($d = self::DAYS - 1; $d >= 0; $d--) {
            $this->simulateDay($today->subDays($d), $d);
        }

        $this->at($today->setTime(10, 0));
        $this->finalTouches($today);

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    private function at(CarbonImmutable $moment): void
    {
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function shopAndUsers(): void
    {
        Shop::current()->update([
            'name' => 'GreenLife Pharmacy',
            'address' => 'House 12, Road 3, Section 6, Mirpur, Dhaka 1216',
            'phone' => '01711000000',
            'licence_no' => 'DL-DHK-000000 (demo)',
        ]);

        app(SettingsService::class)->set([
            'receipt_footer' => 'ধন্যবাদ। Thank you. Medicines once sold are returnable within 7 days with receipt.',
        ]);

        $shopId = Shop::current()->id;
        $make = fn (string $name, string $email, Role $role, string $locale) => User::query()->updateOrCreate(['email' => $email], [
            'name' => $name, 'password' => Hash::make('password'), 'shop_id' => $shopId,
            'role' => $role, 'locale' => $locale, 'is_active' => true, 'email_verified_at' => now(),
        ]);

        $this->owner = $make('Abdul Karim', 'owner@demo.test', Role::Owner, 'en');
        $this->salesmen = [
            $make('Sumon Mia', 'salesman@demo.test', Role::Salesman, 'bn'),
            $make('Rafiq Hasan', 'rafiq@demo.test', Role::Salesman, 'bn'),
        ];
    }

    private function catalog(): void
    {
        $makers = collect(self::MANUFACTURERS)->map(fn ($n) => Manufacturer::query()->create(['name' => $n]))->values();
        $categories = [];
        $used = [];
        $racks = ['A1', 'A2', 'A3', 'B1', 'B2', 'B3', 'C1', 'C2', 'D1', 'D2', 'F1 (fridge)'];
        $barcode = 2000000000000;

        foreach (require __DIR__.'/data/generics.php' as $i => $line) {
            [$generic, $strength, $form, $category, $mrp, $rx, $controlled] = explode('|', $line);
            $categories[$category] ??= Category::query()->create(['name' => $category])->id;
            $brands = $i % 4 === 3 ? 2 : 3;

            for ($b = 0; $b < $brands; $b++) {
                do {
                    $name = self::PREFIXES[mt_rand(0, count(self::PREFIXES) - 1)].self::SUFFIXES[mt_rand(0, count(self::SUFFIXES) - 1)];
                } while (isset($used[$name]));
                $used[$name] = true;

                [$perStrip, $perBox] = $this->packFor($form);
                $pieceMrp = round((float) $mrp * (1 + (mt_rand(-10, 15) / 100)), 2);
                $isFridge = str_contains($generic, 'Insulin');

                $medicine = Medicine::query()->create([
                    'brand_name' => $name,
                    'generic_name' => $generic,
                    'strength' => $strength === '—' ? null : $strength,
                    'dosage_form' => DosageForm::from($form)->value,
                    'manufacturer_id' => $makers[mt_rand(0, $makers->count() - 1)]->id,
                    'category_id' => $categories[$category],
                    'rack_location' => $isFridge ? 'F1 (fridge)' : $racks[mt_rand(0, count($racks) - 2)],
                    'reorder_level' => $this->reorderLevelFor($form, $perStrip),
                    'units_per_strip' => $perStrip,
                    'strips_per_box' => $perBox,
                    'latest_mrp' => $pieceMrp,
                    'prescription_required' => (bool) $rx,
                    'controlled' => (bool) $controlled,
                ]);
                MedicineBarcode::query()->create(['medicine_id' => $medicine->id, 'barcode' => (string) $barcode++]);

                // Popularity: first brand of a generic sells best; a tail of items barely moves.
                $roll = mt_rand(1, 100);
                $this->weights[$medicine->id] = match (true) {
                    $roll <= 8 => 0.0,       // non-moving
                    $roll <= 30 => 0.3,      // slow
                    default => ($b === 0 ? 3.0 : 1.2) * (in_array($form, ['tablet', 'capsule'], true) ? 1.5 : 0.7),
                };
            }
        }

        foreach ($this->weights as $id => $w) {
            for ($k = 0; $k < (int) round($w * 4); $k++) {
                $this->weightedIds[] = $id;
            }
        }
    }

    /** @return array{0: int|null, 1: int|null} [units_per_strip, strips_per_box] */
    private function packFor(string $form): array
    {
        return match ($form) {
            'tablet' => [[10, 10], [10, 5], [14, 2], [6, 5], [10, 3]][mt_rand(0, 4)],
            'capsule' => [[10, 5], [10, 3], [6, 4], [10, 10]][mt_rand(0, 3)],
            'injection' => [null, [1, 5, 10][mt_rand(0, 2)]],
            'suppository' => [5, 2],
            'other' => [null, 20], // ORS sachets: box of 20
            default => [null, null], // bottles, tubes, inhalers
        };
    }

    private function reorderLevelFor(string $form, ?int $perStrip): int
    {
        return match ($form) {
            'tablet', 'capsule' => ($perStrip ?? 10) * mt_rand(3, 10),
            'injection', 'other' => mt_rand(5, 20),
            'suppository' => 10,
            default => mt_rand(3, 8),
        };
    }

    private function suppliersAndCustomers(): void
    {
        $makers = Manufacturer::query()->pluck('id')->all();
        $depots = [
            ['Meghna Life Sciences Depot', 'Meghna Life Sciences', [0, 1]],
            ['Jamuna Therapeutics Depot (Mirpur)', 'Jamuna Therapeutics', [2, 3]],
            ['Surma Healthcare Distribution', 'Surma Healthcare', [4, 5]],
            ['Rupsha Biotech Depot', 'Rupsha Biotech', [6, 7]],
            ['MR: Tanvir Ahmed (Madhumati)', 'Madhumati Drugs', [8]],
            ['Mirpur Medicine Distributors', null, [9, 10]],
            ['Rahman Drug House', null, [11, 0, 4]],
            ['City Pharma Supply', null, [2, 6, 9]],
        ];

        foreach ($depots as $i => [$name, $company, $makerIdx]) {
            $supplier = Supplier::query()->create([
                'name' => $name,
                'company' => $company,
                'phone' => '01'.[7, 8, 9, 6, 5, 3, 4, 7][$i].sprintf('%08d', mt_rand(10000000, 99999999)),
                'address' => self::AREAS[$i % count(self::AREAS)].', Dhaka',
                'opening_due' => $i % 3 === 0 ? mt_rand(5, 30) * 1000 : 0,
                'notes' => $i === 4 ? 'Visits on Sunday and Wednesday.' : null,
            ]);
            $this->supplierMakers[$supplier->id] = array_map(fn ($k) => $makers[$k], $makerIdx);
        }

        $phones = [];
        for ($i = 0; $i < 40; $i++) {
            do {
                $phone = '01'.[3, 5, 6, 7, 8, 9][mt_rand(0, 5)].sprintf('%08d', mt_rand(0, 99999999));
            } while (isset($phones[$phone]));
            $phones[$phone] = true;

            $this->customers[] = Customer::query()->create([
                'name' => self::FIRST_NAMES[mt_rand(0, count(self::FIRST_NAMES) - 1)].' '.self::LAST_NAMES[mt_rand(0, count(self::LAST_NAMES) - 1)],
                'phone' => $phone,
                'address' => self::AREAS[mt_rand(0, count(self::AREAS) - 1)].', Dhaka',
                'notes' => $i % 9 === 0 ? 'Regular customer.' : null,
            ]);
        }
        $this->bakiCustomers = array_slice($this->customers, 0, 14);
    }

    /**
     * Day-one stock already on the shelves. Slow items carry the odd batches that
     * end up expired or near expiry today.
     */
    private function openingStock(CarbonImmutable $today): void
    {
        $ledger = app(StockLedger::class);
        $supplierIds = array_keys($this->supplierMakers);
        $n = 0;

        foreach (Medicine::query()->get() as $m) {
            $w = $this->weights[$m->id];

            if (mt_rand(1, 100) <= 6) {
                continue; // some items start empty (show up as out of stock / reorder)
            }

            $expiry = $today->addMonths(mt_rand(10, 30))->endOfMonth();

            if ($w <= 0.3) {
                $expiry = match ($n++ % 9) {
                    0 => $today->subMonths(mt_rand(1, 2))->endOfMonth(),  // expired
                    1 => $today->endOfMonth(),                             // ≤ 30 days
                    2 => $today->addMonth()->endOfMonth(),                  // ≤ 60 days
                    3 => $today->addMonths(2)->endOfMonth(),                // ≤ 90 days
                    default => $expiry,
                };
            }

            $pieces = max($m->reorder_level, 1) * mt_rand(2, 4);
            $mrp = (float) $m->latest_mrp;
            $supplierId = $this->supplierFor($m);

            $ledger->receive($m, [
                'batch_no' => 'OB'.strtoupper(substr(md5((string) $m->id), 0, 5)),
                'expiry_date' => $expiry->toDateString(),
                'purchase_price' => round($mrp * mt_rand(80, 88) / 100, 2),
                'mrp' => $mrp,
                'supplier_id' => $supplierId ?? $supplierIds[0],
            ], $pieces, MovementType::Opening, null, 'Opening stock', $this->owner->id);
        }
    }

    private function supplierFor(Medicine $m): ?int
    {
        foreach ($this->supplierMakers as $supplierId => $makers) {
            if (in_array($m->manufacturer_id, $makers, true)) {
                return $supplierId;
            }
        }

        return null;
    }

    private function simulateDay(CarbonImmutable $day, int $daysAgo): void
    {
        // Purchases in the morning, roughly every second day, from one or two suppliers.
        if ($daysAgo % 2 === 0) {
            $this->at($day->setTime(10, mt_rand(0, 59)));
            $this->purchaseRound($day, mt_rand(1, 2));
        }

        // ~17 sales a day, between 9 am and 10 pm.
        $count = mt_rand(14, 24);
        // Today's sales stop at the current time so nothing is dated in the future.
        $last = $daysAgo === 0 ? max(9 * 60 + 30, min(22 * 60, $this->nowMinute)) : 22 * 60;
        $times = [];
        for ($i = 0; $i < $count; $i++) {
            $times[] = mt_rand(9 * 60, $last);
        }
        sort($times);

        foreach ($times as $minute) {
            $this->at($day->setTime(intdiv($minute, 60), $minute % 60, mt_rand(0, 59)));
            $this->randomSale();
        }

        // Baki collection and supplier payments in the evening.
        $this->at($day->setTime(21, 30));
        if (mt_rand(1, 100) <= 35) {
            $this->collectBaki($day);
        }
        if ($daysAgo % 7 === 3) {
            $this->paySuppliers($day);
        }
    }

    private function purchaseRound(CarbonImmutable $day, int $suppliers): void
    {
        $service = app(PurchaseService::class);
        $units = app(UnitConverter::class);
        $supplierIds = array_keys($this->supplierMakers);
        shuffle($supplierIds);

        foreach (array_slice($supplierIds, 0, $suppliers) as $supplierId) {
            $medicines = Medicine::query()->withStock()->whereIn('manufacturer_id', $this->supplierMakers[$supplierId])
                ->get()->filter(fn (Medicine $m) => $this->weights[$m->id] > 0 && (int) $m->stock_qty <= $m->reorder_level * 1.5);

            if ($medicines->isEmpty()) {
                continue;
            }

            $items = [];
            foreach ($medicines->shuffle()->take(mt_rand(4, 12)) as $m) {
                $pack = $units->availableUnits($m)[0];
                $mrpPiece = round((float) $m->latest_mrp * (mt_rand(1, 100) <= 8 ? 1.05 : 1), 2);
                $costPiece = round($mrpPiece * mt_rand(80, 88) / 100, 2);
                $packs = max(1, (int) ceil(($m->reorder_level * 2) / $pack['pieces']));

                $items[] = [
                    'medicine_id' => $m->id,
                    'batch_no' => strtoupper(substr(md5($m->id.$day->toDateString()), 0, 2)).mt_rand(1000, 9999),
                    'expiry' => $day->addMonths(mt_rand(14, 30))->format('m/y'),
                    'pack_unit' => $pack['unit'],
                    'pack_qty' => $packs,
                    'bonus_qty' => mt_rand(1, 100) <= 10 ? $pack['pieces'] : 0,
                    'pack_price' => round($costPiece * $pack['pieces'], 2),
                    'mrp' => round($mrpPiece * $pack['pieces'], 2),
                ];
            }

            $subtotal = array_sum(array_map(fn ($i) => $i['pack_price'] * $i['pack_qty'], $items));
            $discount = mt_rand(1, 100) <= 30 ? round($subtotal * 0.02, 2) : 0;
            $paidShare = [0, 0.5, 1, 1, 0.3][mt_rand(0, 4)];

            try {
                $service->create([
                    'supplier_id' => $supplierId,
                    'supplier_invoice_no' => 'SI-'.mt_rand(10000, 99999),
                    'purchase_date' => $day->toDateString(),
                    'discount' => $discount,
                    'paid_amount' => floor(($subtotal - $discount) * $paidShare),
                    'payment_method' => 'cash',
                    'items' => $items,
                ], $this->owner);
            } catch (Throwable) {
                // A rejected invoice (rare rounding edge) is simply skipped in demo data.
            }
        }
    }

    private function randomSale(): void
    {
        $user = mt_rand(1, 100) <= 20 ? $this->owner : $this->salesmen[mt_rand(1, 100) <= 65 ? 0 : 1];
        $lines = [];
        $picked = [];

        for ($i = 0, $n = mt_rand(1, 4); $i < $n; $i++) {
            $id = $this->weightedIds[mt_rand(0, count($this->weightedIds) - 1)];
            if (isset($picked[$id])) {
                continue;
            }
            $picked[$id] = true;
            $m = Medicine::query()->find($id);
            $units = app(UnitConverter::class)->availableUnits($m);
            $hasStrip = collect($units)->contains('unit', 'strip');

            $lines[] = match (true) {
                $hasStrip && mt_rand(1, 100) <= 70 => ['medicine_id' => $id, 'unit' => 'strip', 'unit_qty' => mt_rand(1, 3)],
                $hasStrip => ['medicine_id' => $id, 'unit' => 'piece', 'unit_qty' => mt_rand(2, 8)],
                default => ['medicine_id' => $id, 'unit' => 'piece', 'unit_qty' => mt_rand(1, 2)],
            };
        }

        $customer = null;
        $method = $this->paymentMethod();

        if ($method === 'baki') {
            $customer = $this->bakiCustomers[mt_rand(0, count($this->bakiCustomers) - 1)];
        } elseif (mt_rand(1, 100) <= 20) {
            $customer = $this->customers[mt_rand(0, count($this->customers) - 1)];
        }

        $data = ['items' => $lines, 'customer_id' => $customer?->id, 'payments' => []];
        if (mt_rand(1, 100) <= 12) {
            $data['bill_discount_type'] = 'percent';
            $data['bill_discount_value'] = [2, 3, 5][mt_rand(0, 2)];
        }

        // Price the bill first (inside a rolled-back transaction) to pay the exact amount.
        $total = $this->priceOf($data, $user);
        if ($total === null) {
            return;
        }

        $data['payments'] = match ($method) {
            'cash' => [['method' => 'cash', 'amount' => $this->roundUpCash($total)]],
            'baki' => mt_rand(1, 100) <= 50
                ? [['method' => 'cash', 'amount' => floor($total / 2)], ['method' => 'baki', 'amount' => $total - floor($total / 2)]]
                : [['method' => 'baki', 'amount' => $total]],
            default => [['method' => $method, 'amount' => $total, 'reference' => strtoupper(substr(md5((string) mt_rand()), 0, 8))]],
        };

        try {
            app(SaleService::class)->create($data, $user);
        } catch (Throwable) {
            // Out of stock in the simulation: skip this customer.
        }
    }

    /** @param array<string, mixed> $data */
    private function priceOf(array $data, User $user): ?float
    {
        $total = null;

        try {
            DB::transaction(function () use ($data, $user, &$total) {
                $data['payments'] = [['method' => 'cash', 'amount' => 1000000]];
                $total = (float) app(SaleService::class)->create($data, $user)->total;

                throw new \RuntimeException('rollback');
            });
        } catch (Throwable) {
            // rolled back on purpose (or the sale was impossible: $total stays null)
        }

        return $total;
    }

    private function paymentMethod(): string
    {
        $r = mt_rand(1, 100);

        return match (true) {
            $r <= 68 => 'cash',
            $r <= 83 => 'bkash',
            $r <= 90 => 'nagad',
            $r <= 93 => 'card',
            default => 'baki',
        };
    }

    private function roundUpCash(float $total): float
    {
        $step = $total > 500 ? 100 : ($total > 100 ? 50 : 10);

        return mt_rand(1, 100) <= 40 ? $total : (float) (ceil($total / $step) * $step);
    }

    private function collectBaki(CarbonImmutable $day): void
    {
        $accounts = app(CustomerAccounts::class);
        // Customers at the end of the list are slow payers, so some baki stays overdue.
        $customer = $this->bakiCustomers[mt_rand(0, 8)];
        $due = $accounts->due($customer);

        if ($due < 50) {
            return;
        }

        app(CustomerPaymentService::class)->receive($customer, [
            'amount' => round(min($due, $due * [0.3, 0.5, 1][mt_rand(0, 2)]), 2),
            'method' => mt_rand(1, 100) <= 70 ? 'cash' : 'bkash',
            'paid_on' => $day->toDateString(),
        ], $this->salesmen[0]);
    }

    private function paySuppliers(CarbonImmutable $day): void
    {
        $accounts = app(SupplierAccounts::class);

        foreach ($accounts->withDue(Supplier::query())->get() as $supplier) {
            if ((float) $supplier->due > 2000 && mt_rand(1, 100) <= 60) {
                app(SupplierPaymentService::class)->pay($supplier, [
                    'amount' => floor((float) $supplier->due * [0.4, 0.6, 0.8][mt_rand(0, 2)]),
                    'method' => mt_rand(1, 100) <= 50 ? 'cash' : 'bkash',
                    'paid_on' => $day->toDateString(),
                    'note' => 'Weekly settlement',
                ], $this->owner);
            }
        }
    }

    /** Returns, adjustments, a stock count and a void, spread over recent days. */
    private function finalTouches(CarbonImmutable $today): void
    {
        // Customer returns on recent sales.
        $returns = app(CustomerReturnService::class);
        $sales = Sale::query()->with('items')->where('status', 'completed')
            ->where('sold_at', '>=', $today->subDays(20))->inRandomOrder()->limit(8)->get();
        foreach ($sales as $k => $sale) {
            $item = $sale->items->first();
            $this->at(CarbonImmutable::parse($sale->sold_at)->addDays(mt_rand(1, 3))->min($today->setTime(11, 0)));

            try {
                $returns->create($sale, [[
                    'sale_item_id' => $item->id,
                    'quantity' => max(1, intdiv($item->quantity, 2)),
                    'damaged' => $k === 0,
                ]], $sale->due_amount > 0 ? 'baki_adjust' : 'cash', 'Customer changed prescription', $this->salesmen[0]);
            } catch (Throwable) {
            }
        }

        // One supplier return of a damaged batch.
        $this->at($today->subDays(6)->setTime(12, 0));
        $batch = Batch::query()->inStock()->sellable()->whereNotNull('supplier_id')->where('qty_on_hand', '>', 30)->inRandomOrder()->first();
        if ($batch) {
            app(SupplierReturnService::class)->create(Supplier::query()->find($batch->supplier_id), [
                ['batch_id' => $batch->id, 'quantity' => 10, 'reason' => 'damaged'],
            ], 'Crushed strips in carton', $this->owner, $today->subDays(6)->toDateString());
        }

        // Adjustments: damaged, lost, and a stock count of rack B1.
        $adjust = app(AdjustmentService::class);
        $this->at($today->subDays(10)->setTime(20, 0));
        $b = Batch::query()->inStock()->sellable()->where('qty_on_hand', '>', 20)->inRandomOrder()->first();
        if ($b) {
            $adjust->create('damage', 'Water leak from ceiling', [['batch_id' => $b->id, 'quantity_change' => 5]], $this->owner);
        }
        $this->at($today->subDays(4)->setTime(20, 0));
        $b = Batch::query()->inStock()->sellable()->where('qty_on_hand', '>', 20)->inRandomOrder()->first();
        if ($b) {
            $adjust->create('lost', 'Missing after counter rush', [['batch_id' => $b->id, 'quantity_change' => 2]], $this->owner);
        }
        $this->at($today->subDays(2)->setTime(21, 0));
        $counted = Batch::query()->inStock()->whereHas('medicine', fn ($q) => $q->where('rack_location', 'B1'))->limit(12)->get()
            ->map(fn (Batch $b, $i) => ['batch_id' => $b->id, 'counted_qty' => max(0, $b->qty_on_hand + [0, 0, -1, 2, -3, 0][$i % 6])])
            ->all();
        if ($counted !== []) {
            try {
                $adjust->create('count', 'Monthly shelf count', $counted, $this->owner, 'Rack B1');
            } catch (Throwable $e) {
                $this->command?->warn('Stock count skipped: '.$e->getMessage());
            }
        }

        // One voided sale (wrong customer billed).
        $this->at($today->subDays(1)->setTime(19, 0));
        $sale = Sale::query()->where('status', 'completed')->whereDoesntHave('items', fn ($q) => $q->where('returned_qty', '>', 0))
            ->where('due_amount', 0)->where('sold_at', '>=', $today->subDays(1))->first();
        if ($sale) {
            app(SaleService::class)->void($sale, $this->owner, 'Billed twice by mistake');
        }

        // A couple of baki reminders in the SMS log.
        $this->at($today->setTime(10, 0));
        foreach (array_slice($this->bakiCustomers, 10, 2) as $c) {
            try {
                app(BakiReminderService::class)->send($c, $this->owner->id);
            } catch (Throwable) {
            }
        }
    }
}
