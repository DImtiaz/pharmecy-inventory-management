<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SetUserLocale
{
    /**
     * Apply the user's language and log out deactivated users.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect('/login')->withErrors(['email' => __('Your account is deactivated.')]);
        }

        if ($user !== null && in_array($user->locale, ['en', 'bn'], true)) {
            app()->setLocale($user->locale);
        }

        return $next($request);
    }
}
