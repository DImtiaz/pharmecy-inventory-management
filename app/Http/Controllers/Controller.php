<?php

namespace App\Http\Controllers;

use App\Exceptions\StockException;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;

abstract class Controller
{
    protected function toast(string $message, string $type = 'success'): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }

    protected function isOwner(): bool
    {
        return (bool) request()->user()?->isOwner();
    }

    /**
     * Run a business action and turn domain errors into a form error + toast.
     *
     * @param  Closure(): RedirectResponse  $action
     */
    protected function attempt(Closure $action, string $errorKey = 'general'): RedirectResponse
    {
        try {
            return $action();
        } catch (StockException|InvalidArgumentException $e) {
            $this->toast($e->getMessage(), 'error');

            throw ValidationException::withMessages([$errorKey => $e->getMessage()]);
        }
    }
}
