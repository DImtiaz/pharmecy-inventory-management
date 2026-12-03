<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('users/index', [
            'users' => User::query()->orderByDesc('role')->orderBy('name')->get()
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role->value,
                    'is_active' => $u->is_active,
                    'created_at' => $u->created_at?->toIso8601String(),
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('users/form', ['user' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $user = User::query()->create($data + ['shop_id' => Shop::current()->id, 'locale' => 'bn', 'email_verified_at' => now()]);
        activity()->performedOn($user)->withProperties(['role' => $user->role->value])->log('user.created');
        $this->toast(__('User created.'));

        return redirect()->route('users.index');
    }

    public function edit(User $user): Response
    {
        return Inertia::render('users/form', ['user' => [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
            'role' => $user->role->value, 'is_active' => $user->is_active,
        ]]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        if ($user->is($request->user()) && ($data['role'] !== Role::Owner->value || ! $data['is_active'])) {
            return back()->withErrors(['role' => __('You cannot demote or deactivate yourself.')]);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);
        activity()->performedOn($user)->withProperties(['role' => $user->role->value, 'is_active' => $user->is_active])->log('user.updated');
        $this->toast(__('User saved.'));

        return redirect()->route('users.index');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::enum(Role::class)],
            'is_active' => ['boolean'],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::defaults()],
        ]) + ['is_active' => $request->boolean('is_active', true)];
    }
}
