<?php

namespace App\Http\Controllers\Modules\Acl;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $users = User::query()
            ->with(['role:id,name', 'branches:id,name'])
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', "%{$s}%")->orWhere('email', 'ilike', "%{$s}%")))
            ->when($request->input('role_id'), fn ($q, $r) => $q->where('role_id', $r))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderBy('name')->paginate(15)->withQueryString();

        return Inertia::render('acl/users/Index', [
            'users' => $users->through(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'status' => $u->status,
                'role_id' => $u->role_id, 'role' => $u->role?->name, 'has_full_access' => $u->has_full_access,
                'branch_ids' => $u->branches->pluck('id'), 'branches' => $u->branches->pluck('name'),
                'last_login_at' => $u->last_login_at?->toIso8601String(),
                'two_factor' => (bool) $u->two_factor_confirmed_at,
            ]),
            'roles' => Role::orderBy('name')->get(['id', 'name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'filters' => $request->only('search', 'role_id', 'status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role_id' => ['required', 'exists:roles,id'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'has_full_access' => ['boolean'],
            'branch_ids' => ['array'],
            'branch_ids.*' => ['exists:branches,id'],
        ]);

        $user = User::create([
            ...collect($data)->only('name', 'email', 'password', 'role_id', 'status')->all(),
            'has_full_access' => $this->canGrantFullAccess($request) && ($data['has_full_access'] ?? false),
            'email_verified_at' => now(),
        ]);
        $user->branches()->sync($data['branch_ids'] ?? []);

        AuditLog::record('user.created', $user, "Created user {$user->email}");

        return back()->with('success', 'User created.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8'],
            'role_id' => ['required', 'exists:roles,id'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'has_full_access' => ['boolean'],
            'branch_ids' => ['array'],
            'branch_ids.*' => ['exists:branches,id'],
        ]);

        if ($user->id === $request->user()->id && $data['status'] !== 'active') {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $changes = [];
        if ($user->role_id !== (int) $data['role_id']) {
            $changes['role'] = [$user->role?->name, Role::find($data['role_id'])->name];
        }
        if ($user->status !== $data['status']) {
            $changes['status'] = [$user->status, $data['status']];
        }

        $payload = collect($data)->only('name', 'email', 'role_id', 'status')->all();
        if (! empty($data['password'])) {
            $payload['password'] = $data['password'];
            $changes['password'] = 'changed';
        }
        if ($this->canGrantFullAccess($request)) {
            $payload['has_full_access'] = $data['has_full_access'] ?? false;
        }

        $user->update($payload);
        $user->branches()->sync($data['branch_ids'] ?? []);

        AuditLog::record('user.updated', $user, "Updated user {$user->email}", $changes);

        return back()->with('success', 'User updated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        AuditLog::record('user.deleted', $user, "Deleted user {$user->email}");
        $user->branches()->detach();
        $user->delete();

        return back()->with('success', 'User deleted.');
    }

    private function canGrantFullAccess(Request $request): bool
    {
        return (bool) $request->user()->has_full_access;
    }
}
