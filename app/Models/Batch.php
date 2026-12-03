<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToShop;
use Carbon\CarbonImmutable;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A batch of one medicine. `qty_on_hand` is a cache of the ledger sum and is
 * guarded: only App\Services\Stock\StockLedger may change it.
 *
 * @property int $id
 * @property int $shop_id
 * @property int $medicine_id
 * @property int|null $supplier_id
 * @property string $batch_no
 * @property CarbonImmutable|null $mfg_date
 * @property CarbonImmutable $expiry_date
 * @property string $purchase_price
 * @property string $mrp
 * @property int $qty_on_hand
 */
class Batch extends Model
{
    /** @use HasFactory<BatchFactory> */
    use BelongsToShop, HasFactory;

    protected $guarded = ['id', 'qty_on_hand'];

    /** Purchase price is owner-only; it must be made visible explicitly. */
    protected $hidden = ['purchase_price'];

    protected function casts(): array
    {
        return [
            'mfg_date' => DateOnly::class,
            'expiry_date' => DateOnly::class,
            'purchase_price' => 'decimal:2',
            'mrp' => 'decimal:2',
            'qty_on_hand' => 'integer',
        ];
    }

    /** @return BelongsTo<Medicine, $this> */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class)->withTrashed();
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function isExpired(?CarbonImmutable $today = null): bool
    {
        return $this->expiry_date->lt(($today ?? CarbonImmutable::today())->startOfDay());
    }

    public function daysToExpiry(?CarbonImmutable $today = null): int
    {
        return (int) ($today ?? CarbonImmutable::today())->startOfDay()->diffInDays($this->expiry_date, false);
    }

    /**
     * Batches that may be sold today (not expired).
     *
     * @param  Builder<Batch>  $query
     */
    public function scopeSellable(Builder $query): void
    {
        $query->whereDate('expiry_date', '>=', CarbonImmutable::today()->toDateString());
    }

    /** @param  Builder<Batch>  $query */
    public function scopeInStock(Builder $query): void
    {
        $query->where('qty_on_hand', '>', 0);
    }

    /** @param  Builder<Batch>  $query */
    public function scopeExpired(Builder $query): void
    {
        $query->whereDate('expiry_date', '<', CarbonImmutable::today()->toDateString());
    }
}
