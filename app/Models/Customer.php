<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToShop, HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** @return HasMany<CustomerPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    /** @return HasMany<CustomerReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(CustomerReturn::class);
    }
}
