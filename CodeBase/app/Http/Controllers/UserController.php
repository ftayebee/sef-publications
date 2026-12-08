<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administrator-only account management (teachers are created here).
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(UserRole::values())],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $users = User::query()
            ->withCount('questions')
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(
                fn ($w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('email', 'like', '%'.$q.'%')
            ))
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->paginate(config('examcare.pagination.default'))
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'is_active' => $user->is_active,
                'questions_count' => $user->questions_count,
                'created_at' => $user->created_at?->toIso8601String(),
            ]);

        return Inertia::render('users/Index', [
            'users' => $users,
            'filters' => (object) $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'role' => ['required', Rule::in(UserRole::values())],
            'is_active' => ['required', 'boolean'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);
        $user->role = UserRole::from($data['role']);
        $user->is_active = $data['is_active'];
        $user->email_verified_at = now();
        $user->save();

        return back()->with('success', "Account created for {$user->name}.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user)],
            'role' => ['required', Rule::in(UserRole::values())],
            'is_active' => ['required', 'boolean'],
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ]);

        // An admin cannot lock themselves out or remove their own admin rights.
        if ($user->is($request->user()) && ($data['role'] !== UserRole::Admin->value || ! $data['is_active'])) {
            return back()->withErrors(['role' => 'You cannot change your own role or deactivate your own account.']);
        }

        $user->fill(['name' => $data['name'], 'email' => $data['email']]);
        $user->role = UserRole::from($data['role']);
        $user->is_active = $data['is_active'];

        if (filled($data['password'] ?? null)) {
            $user->password = $data['password'];
        }

        $user->save();

        return back()->with('success', "{$user->name} was updated.");
    }
}
