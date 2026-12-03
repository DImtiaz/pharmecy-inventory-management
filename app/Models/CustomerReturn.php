<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerReturn extends Model
{
    use BelongsToShop;

    protected $guarded = ['id'];

    protected $hidden = ['cost_total'];

    protected function casts(): array
    {
        return [
            'return_date' => DateOnly::class,
            'total_amount' => 'decimal:2',
            'cost_total' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CustomerReturnItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CustomerReturnItem::class);
    }
}
