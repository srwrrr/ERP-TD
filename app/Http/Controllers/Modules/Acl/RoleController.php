<?php

namespace App\Http\Controllers\Modules\Acl;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\ModuleRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        $roles = Role::query()
            ->withCount(['users', 'permissions'])
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', "%{$s}%")->orWhere('description', 'ilike', "%{$s}%")))
            ->when($request->input('type') === 'system', fn ($q) => $q->where('is_system', true))
            ->when($request->input('type') === 'custom', fn ($q) => $q->where('is_system', false))
            ->orderByDesc('is_system')->orderBy('name')
            ->paginate(15)->withQueryString();

        return Inertia::render('acl/roles/Index', [
            'roles' => $roles,
            'stats' => [
                'total' => Role::count(),
                'system' => Role::where('is_system', true)->count(),
                'custom' => Role::where('is_system', false)->count(),
                'default' => Role::where('is_default', true)->count(),
            ],
            'filters' => $request->only('search', 'type'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('acl/roles/Form', ['role' => null, 'matrix' => $this->matrix(), 'granted' => [], 'scopes' => (object) []]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $role = Role::create([
            'name' => $data['name'], 'slug' => $this->uniqueSlug($data['name']),
            'description' => $data['description'] ?? null, 'is_default' => $data['is_default'] ?? false,
        ]);
        $role->permissions()->sync($this->grants($data));

        AuditLog::record('role.created', $role, "Created role {$role->name}", ['permissions' => count($data['permission_ids'] ?? [])]);

        return to_route('acl.roles.index')->with('success', 'Role created.');
    }

    public function edit(Role $role): Response
    {
        return Inertia::render('acl/roles/Form', [
            'role' => $role->only('id', 'name', 'slug', 'description', 'is_system', 'is_default'),
            'matrix' => $this->matrix(),
            'granted' => $role->permissions()->pluck('permissions.id'),
            'scopes' => $role->permissions()->get()->mapWithKeys(fn ($p) => [$p->id => $p->pivot->data_scope]),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $data = $this->validated($request, $role);

        $before = $role->permissions()->pluck('permissions.slug')->sort()->values();
        $scopesBefore = $role->permissions()->pluck('role_permissions.data_scope', 'permissions.slug');

        $role->update([
            'name' => $data['name'], 'description' => $data['description'] ?? null,
            'is_default' => $data['is_default'] ?? false,
        ]);
        $role->permissions()->sync($this->grants($data));

        $after = $role->permissions()->pluck('permissions.slug')->sort()->values();
        $scopesAfter = $role->permissions()->pluck('role_permissions.data_scope', 'permissions.slug');

        // Scope changes on permissions that stayed granted (new grants are already listed under "added").
        $scopeChanges = $scopesAfter->filter(fn ($scope, $slug) => $scopesBefore->has($slug) && $scopesBefore[$slug] !== $scope)
            ->map(fn ($scope, $slug) => "{$scopesBefore[$slug]} → {$scope}");

        AuditLog::record('role.updated', $role, "Updated role {$role->name}", [
            'added' => $after->diff($before)->values(), 'removed' => $before->diff($after)->values(),
            'scope_changed' => $scopeChanges,
        ]);

        return to_route('acl.roles.index')->with('success', 'Role updated.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('error', 'System roles cannot be deleted.');
        }
        if ($role->users()->exists()) {
            return back()->with('error', 'This role is assigned to users. Reassign them first.');
        }

        $role->permissions()->detach();
        $role->delete();
        AuditLog::record('role.deleted', $role, "Deleted role {$role->name}");

        return to_route('acl.roles.index')->with('success', 'Role deleted.');
    }

    /** @return array<string,mixed> */
    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('roles', 'name')->ignore($role?->id)->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:255'],
            'is_default' => ['boolean'],
            'permission_ids' => ['array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
            'scopes' => ['array'],
            'scopes.*' => ['in:'.implode(',', User::SCOPES)],
        ]);
    }

    /** @return array<int,array{data_scope:string}> permission id => pivot attributes (default scope: branch) */
    private function grants(array $data): array
    {
        $scopes = $data['scopes'] ?? [];

        return collect($data['permission_ids'] ?? [])->mapWithKeys(fn ($id) => [(int) $id => ['data_scope' => $scopes[$id] ?? 'branch']])->all();
    }

    private function uniqueSlug(string $name): string
    {
        $slug = Str::slug($name);
        $base = $slug;
        $i = 2;
        while (Role::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /** Module → screen → [permission id, action] grid for the role editor. */
    private function matrix(): array
    {
        $perms = Permission::query()->get()->groupBy('sub_module_id');

        return Module::query()->with('subModules')->orderBy('sort_order')->get()->map(fn ($m) => [
            'name' => $m->name, 'slug' => $m->slug,
            'screens' => $m->subModules->map(fn ($s) => [
                'name' => $s->name, 'slug' => $s->slug,
                'permissions' => ($perms[$s->id] ?? collect())->map(fn ($p) => [
                    'id' => $p->id, 'action' => $p->action, 'label' => ModuleRegistry::actionLabel($p->action),
                ])->values(),
            ]),
        ])->all();
    }
}
