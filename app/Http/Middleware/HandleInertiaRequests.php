<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use App\Services\AlertService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Shared props. Never put purchase prices or profit here.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'locale' => $user->locale,
                    'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                    'email_verified_at' => $user->email_verified_at?->toISOString(),
                    'created_at' => $user->created_at?->toISOString(),
                    'updated_at' => $user->updated_at?->toISOString(),
                ] : null,
                'isOwner' => (bool) $user?->isOwner(),
            ],
            'shop' => fn () => $user ? ['name' => Shop::current()->name] : null,
            'locale' => $locale,
            'translations' => fn () => $this->translations($locale),
            'alertCount' => fn () => $user ? app(AlertService::class)->count() : 0,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function translations(string $locale): array
    {
        if ($locale === 'en') {
            return [];
        }

        $path = lang_path("{$locale}.json");

        return File::exists($path) ? (array) json_decode((string) File::get($path), true) : [];
    }
}
