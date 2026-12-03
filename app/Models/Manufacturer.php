<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Database\Factories\ManufacturerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Manufacturer extends Model
{
    /** @use HasFactory<ManufacturerFactory> */
    use BelongsToShop, HasFactory;

    protected $guarded = ['id'];

    /** @return HasMany<Medicine, $this> */
    public function medicines(): HasMany
    {
        return $this->hasMany(Medicine::class);
    }
}
