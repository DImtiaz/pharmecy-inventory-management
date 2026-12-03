<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShopSettingsController extends Controller
{
    public function edit(SettingsService $settings): Response
    {
        $shop = Shop::current();
        $s = $settings->all();

        return Inertia::render('shop-settings/edit', [
            'shop' => [
                'name' => $shop->name,
                'address' => $shop->address,
                'phone' => $shop->phone,
                'licence_no' => $shop->licence_no,
                'logo_url' => $shop->logo_path ? '/shop-settings/logo?v='.$shop->updated_at?->timestamp : null,
            ],
            'settings' => [
                'receipt_footer' => (string) ($s['receipt_footer'] ?? ''),
                'max_discount_percent' => (float) $s['max_discount_percent'],
                'near_expiry_days' => $settings->nearExpiryDays(),
                'purchase_expiry_warning_months' => (int) $s['purchase_expiry_warning_months'],
                'price_change_warning_percent' => (float) $s['price_change_warning_percent'],
                'printer_width' => (string) $s['printer_width'],
                'baki_reminders_auto' => (bool) ($s['baki_reminders_auto'] ?? false),
            ],
        ]);
    }

    public function update(Request $request, SettingsService $settings): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'licence_no' => ['nullable', 'string', 'max:100'],
            'logo' => ['nullable', 'image', 'max:1024'],
            'remove_logo' => ['boolean'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'max_discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'near_expiry_days' => ['required', 'array', 'size:3'],
            'near_expiry_days.*' => ['required', 'integer', 'min:1', 'max:730', 'distinct'],
            'purchase_expiry_warning_months' => ['required', 'integer', 'min:0', 'max:36'],
            'price_change_warning_percent' => ['required', 'numeric', 'min:1', 'max:100'],
            'printer_width' => ['required', 'in:80mm,58mm'],
            'baki_reminders_auto' => ['boolean'],
        ], ['phone.regex' => __('Phone must be in 01XXXXXXXXX format.')]);

        $shop = Shop::current();
        $shopData = collect($data)->only(['name', 'address', 'phone', 'licence_no'])->all();

        if ($request->hasFile('logo')) {
            if ($shop->logo_path) {
                Storage::disk('local')->delete($shop->logo_path);
            }
            $shopData['logo_path'] = $request->file('logo')->store('logos', 'local');
        } elseif ($request->boolean('remove_logo') && $shop->logo_path) {
            Storage::disk('local')->delete($shop->logo_path);
            $shopData['logo_path'] = null;
        }

        $shop->update($shopData);

        $days = array_map('intval', $data['near_expiry_days']);
        rsort($days);

        $settings->set([
            'receipt_footer' => $data['receipt_footer'] ?? '',
            'max_discount_percent' => (float) $data['max_discount_percent'],
            'near_expiry_days' => $days,
            'purchase_expiry_warning_months' => (int) $data['purchase_expiry_warning_months'],
            'price_change_warning_percent' => (float) $data['price_change_warning_percent'],
            'printer_width' => $data['printer_width'],
            'baki_reminders_auto' => $request->boolean('baki_reminders_auto'),
        ]);

        activity()->performedOn($shop)->log('settings.updated');
        $this->toast(__('Settings saved.'));

        return back();
    }

    public function logo(): StreamedResponse
    {
        $path = Shop::current()->logo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
