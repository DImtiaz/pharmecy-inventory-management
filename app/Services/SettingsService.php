<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Shop;

/**
 * Shop settings with defaults from config/pharmacy.php.
 */
class SettingsService
{
    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->cache === null) {
            $stored = Setting::query()->where('shop_id', Shop::current()->id)->pluck('value', 'key')->all();
            $this->cache = array_merge(config('pharmacy.defaults'), $stored);
        }

        return $this->cache;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /** @param array<string, mixed> $values */
    public function set(array $values): void
    {
        $shopId = Shop::current()->id;

        foreach ($values as $key => $value) {
            Setting::query()->updateOrCreate(['shop_id' => $shopId, 'key' => $key], ['value' => $value]);
        }

        $this->cache = null;
    }

    public function maxDiscountPercent(): float
    {
        return (float) $this->get('max_discount_percent', 10);
    }

    /** @return list<int> sorted descending, e.g. [90, 60, 30] */
    public function nearExpiryDays(): array
    {
        $days = array_map('intval', (array) $this->get('near_expiry_days', [90, 60, 30]));
        rsort($days);

        return array_values($days);
    }
}
