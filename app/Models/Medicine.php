<?php

namespace App\Models;

use App\Enums\DosageForm;
use App\Models\Concerns\BelongsToShop;
use Database\Factories\MedicineFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $shop_id
 * @property string $brand_name
 * @property string $generic_name
 * @property string|null $strength
 * @property DosageForm $dosage_form
 * @property int|null $manufacturer_id
 * @property int|null $category_id
 * @property string|null $rack_location
 * @property int $reorder_level
 * @property int|null $units_per_strip
 * @property int|null $strips_per_box
 * @property string $latest_mrp
 * @property bool $prescription_required
 * @property bool $controlled
 * @property bool $is_active
 */
class Medicine extends Model
{
    /** @use HasFactory<MedicineFactory> */
    use BelongsToShop, HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'dosage_form' => DosageForm::class,
            'reorder_level' => 'integer',
            'units_per_strip' => 'integer',
            'strips_per_box' => 'integer',
            'latest_mrp' => 'decimal:2',
            'prescription_required' => 'boolean',
            'controlled' => 'boolean',
            'is_active' => 'boolean',
            'pieces_per_pack' => 'integer',
            'edited_by_user' => 'boolean',
        ];
    }

    /** @return BelongsTo<Manufacturer, $this> */
    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<MedicineBarcode, $this> */
    public function barcodes(): HasMany
    {
        return $this->hasMany(MedicineBarcode::class);
    }

    /** @return HasMany<Batch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** @return HasMany<PurchaseItem, $this> */
    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /** @return HasMany<SaleItem, $this> */
    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function displayName(): string
    {
        return trim($this->brand_name.' '.($this->strength ?? ''));
    }

    public function pieceLabel(): string
    {
        return $this->dosage_form->pieceLabel();
    }

    /**
     * Search by brand, generic (prefix) or exact barcode.
     *
     * @param  Builder<Medicine>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        $query->where(function (Builder $q) use ($term, $like) {
            $q->where('brand_name', 'like', $like)
                ->orWhere('generic_name', 'like', $like)
                ->orWhereHas('barcodes', fn (Builder $b) => $b->where('barcode', $term));

            // Also match words inside names ("para" finds "Napa (Paracetamol)").
            if (mb_strlen($term) >= 3) {
                $q->orWhere('generic_name', 'like', '% '.$like);
            }
        });

        // Same matches, ranked: exact brand, brand starts with the term, then
        // generic-name matches. Callers' own orderBy (brand name) sorts within each rank.
        $query->orderByRaw(
            'CASE WHEN LOWER(medicines.brand_name) = LOWER(?) THEN 0 WHEN medicines.brand_name LIKE ? THEN 1 WHEN medicines.generic_name LIKE ? THEN 2 ELSE 3 END',
            [$term, $like, $like],
        );
    }

    /**
     * Adds `stock_qty` (sum of qty on hand across all batches).
     *
     * @param  Builder<Medicine>  $query
     */
    public function scopeWithStock(Builder $query): void
    {
        $query->withSum('batches as stock_qty', 'qty_on_hand');
    }
}
