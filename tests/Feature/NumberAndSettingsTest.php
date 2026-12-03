<?php

use App\Services\NumberGenerator;
use App\Services\SettingsService;

it('generates sequential yearly numbers per prefix', function () {
    $gen = app(NumberGenerator::class);

    expect($gen->next('INV', 2026))->toBe('INV-2026-000001')
        ->and($gen->next('INV', 2026))->toBe('INV-2026-000002')
        ->and($gen->next('PUR', 2026))->toBe('PUR-2026-000001')
        ->and($gen->next('INV', 2027))->toBe('INV-2027-000001');
});

it('falls back to config defaults and stores overrides', function () {
    $settings = app(SettingsService::class);

    expect($settings->maxDiscountPercent())->toBe(10.0);

    $settings->set(['max_discount_percent' => 5, 'near_expiry_days' => [30, 90, 60]]);

    expect($settings->maxDiscountPercent())->toBe(5.0)
        ->and($settings->nearExpiryDays())->toBe([90, 60, 30]);
});
