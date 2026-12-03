<?php

namespace App\Models;

use Database\Factories\ShopFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $licence_no
 * @property string|null $logo_path
 */
class Shop extends Model
{
    /** @use HasFactory<ShopFactory> */
    use HasFactory;

    protected $fillable = ['name', 'address', 'phone', 'licence_no', 'logo_path'];

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * The single shop this install serves (single-shop mode, see DECISIONS.md).
     */
    public static function current(): self
    {
        return once(fn () => static::query()->orderBy('id')->firstOr(fn () => static::query()->create([
            'name' => config('app.name'),
        ])));
    }
}
