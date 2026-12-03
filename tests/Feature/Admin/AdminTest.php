<?php

use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Shop;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\Sales\SaleService;
use App\Services\SettingsService;
use App\Services\Sms\LogSmsDriver;
use App\Services\Sms\SmsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->salesman = User::factory()->salesman()->create();
});

it('lets the owner create, edit and deactivate a salesman', function () {
    $this->actingAs($this->owner)->post('/users', [
        'name' => 'New Staff', 'email' => 'staff@shop.test', 'role' => 'salesman', 'is_active' => true, 'password' => 'secret-pass-1',
    ])->assertRedirect('/users');

    $staff = User::query()->where('email', 'staff@shop.test')->sole();
    expect($staff->isOwner())->toBeFalse();

    $this->actingAs($this->owner)->put("/users/{$staff->id}", [
        'name' => 'New Staff', 'email' => 'staff@shop.test', 'role' => 'salesman', 'is_active' => false, 'password' => '',
    ])->assertRedirect();
    expect($staff->fresh()->is_active)->toBeFalse();

    // A deactivated user is logged out on the next request.
    $this->actingAs($staff->fresh())->get('/dashboard')->assertRedirect();
});

it('stops the owner from locking themselves out', function () {
    $this->actingAs($this->owner)->put("/users/{$this->owner->id}", [
        'name' => $this->owner->name, 'email' => $this->owner->email, 'role' => 'salesman', 'is_active' => true,
    ])->assertSessionHasErrors('role');
    expect($this->owner->fresh()->isOwner())->toBeTrue();
});

it('saves shop settings and logo', function () {
    Storage::fake('local');

    $this->actingAs($this->owner)->post('/shop-settings', [
        'name' => 'Test Pharmacy', 'address' => 'Mirpur', 'phone' => '01711111111', 'licence_no' => 'DL-1',
        'logo' => UploadedFile::fake()->image('logo.png', 100, 100),
        'receipt_footer' => 'Thanks', 'max_discount_percent' => 7, 'near_expiry_days' => [30, 120, 60],
        'purchase_expiry_warning_months' => 4, 'price_change_warning_percent' => 20, 'printer_width' => '58mm',
        'baki_reminders_auto' => true,
    ])->assertSessionHasNoErrors();

    $shop = Shop::query()->first();
    expect($shop->name)->toBe('Test Pharmacy')->and($shop->logo_path)->not->toBeNull();
    Storage::disk('local')->assertExists($shop->logo_path);

    $settings = new SettingsService;
    expect($settings->maxDiscountPercent())->toBe(7.0)
        ->and($settings->nearExpiryDays())->toBe([120, 60, 30])
        ->and($settings->get('printer_width'))->toBe('58mm');

    $this->actingAs($this->owner)->post('/shop-settings', ['name' => 'X', 'phone' => '12345', 'max_discount_percent' => 5, 'near_expiry_days' => [1, 2, 3], 'purchase_expiry_warning_months' => 1, 'price_change_warning_percent' => 5, 'printer_width' => '80mm'])
        ->assertSessionHasErrors('phone');
});

it('blocks salesman from admin screens', function () {
    foreach (['/users', '/users/create', '/shop-settings', '/activity', '/sms-logs', '/backups'] as $url) {
        $this->actingAs($this->salesman)->get($url)->assertForbidden();
    }
    $this->actingAs($this->salesman)->post('/shop-settings', [])->assertForbidden();
});

it('records activity and shows it to the owner', function () {
    $medicine = Medicine::factory()->create();
    $batch = stockIn($medicine, 10);
    $this->actingAs($this->owner)->post('/adjustments', ['type' => 'damage', 'reason' => 'Broken', 'items' => [['batch_id' => $batch->id, 'quantity' => 1]]]);

    $this->actingAs($this->owner)->get('/activity')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('activity/index')
            ->where('activities.data.0.action', 'stock.adjusted')
            ->where('activities.data.0.user', $this->owner->name));
});

it('logs baki reminders through the SMS service instead of sending', function () {
    expect(app(SmsService::class))->toBeInstanceOf(LogSmsDriver::class);

    $medicine = Medicine::factory()->create();
    stockIn($medicine, 10, mrp: 10);
    $customer = Customer::factory()->create();
    app(SaleService::class)->create([
        'customer_id' => $customer->id,
        'items' => [['medicine_id' => $medicine->id, 'unit' => 'piece', 'unit_qty' => 2]],
        'payments' => [['method' => 'baki', 'amount' => 20]],
    ], $this->salesman);

    $this->actingAs($this->salesman)->post("/customers/{$customer->id}/remind")->assertRedirect();

    $log = SmsLog::query()->sole();
    expect($log->to)->toBe($customer->phone)
        ->and($log->status)->toBe('logged')
        ->and($log->message)->toContain('বাকি')->toContain('Tk 20.00');

    $paid = Customer::factory()->create();
    $this->actingAs($this->salesman)->post("/customers/{$paid->id}/remind")->assertSessionHasErrors('general');
});

it('refuses demo:reset when demo mode is off', function () {
    config(['pharmacy.demo_mode' => false]);
    $this->artisan('demo:reset')->assertFailed();
});

it('runs the daily alerts command', function () {
    $this->artisan('alerts:daily')->assertSuccessful();
});

it('rejects path tricks in backup downloads', function () {
    $this->actingAs($this->owner)->get('/backups/..%2F.env')->assertNotFound();
    $this->actingAs($this->owner)->get('/backups')->assertOk();
});
