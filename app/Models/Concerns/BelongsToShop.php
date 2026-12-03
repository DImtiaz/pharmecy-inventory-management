<?php

namespace App\Models\Concerns;

use App\Models\Shop;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fills shop_id with the current shop. Single-shop today; kept so branches can be added later.
 */
trait BelongsToShop
{
    public static function bootBelongsToShop(): void
    {
        static::creating(function ($model): void {
            if (empty($model->shop_id)) {
                $model->shop_id = Shop::current()->id;
            }
        });
    }

    /** @return BelongsTo<Shop, $this> */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
