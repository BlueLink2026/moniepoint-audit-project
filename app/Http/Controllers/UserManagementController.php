<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function __construct(
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function index(): View
    {
        $users = User::query()
            ->orderByRaw("CASE role WHEN 'admin' THEN 1 WHEN 'auditor' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get();

        return view('audit.users.index', [
            'users' => $users,
            'roles' => UserRole::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'department' => ['nullable', 'string', 'max:120'],
            'role' => ['required', Rule::enum(UserRole::class)],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $created = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'department' => $validated['department'] ?: 'Internal Audit',
            'role' => UserRole::from($validated['role']),
            'password' => Hash::make($validated['password']),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->auditTrail->record('GOVERNANCE', 'Audit User Provisioned', $created->email, null, [
            'summary' => "Provisioned {$created->name} with {$created->role->label()} role",
            'target_role' => $created->role->value,
        ], $request->user(), $request);

        return redirect()
            ->route('audit.users')
            ->with('status', "User {$validated['name']} created with {$validated['role']} access.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', Rule::enum(UserRole::class)],
            'is_active' => ['required', 'boolean'],
            'department' => ['nullable', 'string', 'max:120'],
        ]);

        $newRole = UserRole::from($validated['role']);
        $newActive = (bool) $validated['is_active'];

        if ($request->user()->is($user) && (! $newActive || $newRole !== UserRole::Admin)) {
            return back()->withErrors([
                'user' => 'You cannot remove your own Admin role or deactivate your own session.',
            ]);
        }

        if ($user->isAdmin() && ($newRole !== UserRole::Admin || ! $newActive)) {
            $otherActiveAdmins = User::query()
                ->where('role', UserRole::Admin->value)
                ->where('is_active', true)
                ->whereKeyNot($user->getKey())
                ->count();

            if ($otherActiveAdmins === 0) {
                return back()->withErrors([
                    'user' => 'At least one active Admin account must remain enabled.',
                ]);
            }
        }

        $user->forceFill([
            'role' => $newRole,
            'is_active' => $newActive,
            'department' => $validated['department'] ?: $user->department,
        ])->save();

        $this->auditTrail->record('GOVERNANCE', 'RBAC Policy Updated', $user->email, null, [
            'summary' => "Updated {$user->name} to {$newRole->label()} (active: ".($newActive ? 'yes' : 'no').')',
            'target_role' => $newRole->value,
            'is_active' => $newActive,
        ], $request->user(), $request);

        return redirect()
            ->route('audit.users')
            ->with('status', "Updated access policy for {$user->name}.");
    }
}
