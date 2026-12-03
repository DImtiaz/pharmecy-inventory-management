<?php

namespace App\Services;

use App\Models\NumberSequence;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free yearly document numbers such as INV-2026-000001.
 */
class NumberGenerator
{
    public function next(string $prefix, ?int $year = null): string
    {
        $year ??= (int) now()->format('Y');
        $shopId = Shop::current()->id;

        return DB::transaction(function () use ($prefix, $year, $shopId) {
            NumberSequence::query()->insertOrIgnore([
                'shop_id' => $shopId, 'prefix' => $prefix, 'year' => $year, 'last_number' => 0,
            ]);

            $seq = NumberSequence::query()
                ->where(['shop_id' => $shopId, 'prefix' => $prefix, 'year' => $year])
                ->lockForUpdate()
                ->firstOrFail();

            $next = $seq->last_number + 1;
            NumberSequence::query()->whereKey($seq->id)->update(['last_number' => $next]);

            return sprintf('%s-%d-%06d', $prefix, $year, $next);
        });
    }
}
