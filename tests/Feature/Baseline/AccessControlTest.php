<?php

namespace Tests\Feature\Baseline;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Support\ModuleRegistry;

class AccessControlTest extends BaselineTestCase
{
    public function test_guests_are_redirected_to_login_for_every_module_route(): void
    {
        foreach (['/modules/acl/role-management', '/modules/item/items', '/modules/inventory/stock-summary'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_a_user_without_the_permission_gets_403(): void
    {
        $staff = $this->userWithRole('staff', ['FS']); // view-only on item + inventory

        $this->actingAs($staff)->get('/modules/acl/role-management')->assertForbidden();
        $this->actingAs($staff)->get('/modules/item/items/create')->assertForbidden();
        $this->actingAs($staff)->get('/modules/item/items')->assertOk();
    }

    public function test_write_endpoints_are_enforced_on_the_server_not_just_hidden_in_the_ui(): void
    {
        $staff = $this->userWithRole('staff', ['FS']);

        $this->actingAs($staff)->post('/modules/item/brand', ['name' => 'Sneaky'])->assertForbidden();
        $this->assertDatabaseMissing('brands', ['name' => 'Sneaky']);
    }

    public function test_every_module_route_declares_a_registered_permission(): void
    {
        $registered = Permission::pluck('slug')->all();

        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'modules/')) {
                continue;
            }
            $declared = collect($route->gatherMiddleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'));
            $this->assertNotNull($declared, "Route {$route->uri()} has no permission middleware");
            $this->assertContains(substr($declared, 11), $registered, "Route {$route->uri()} uses an unregistered permission");
        }
    }

    public function test_registry_generates_a_permission_for_every_screen_action(): void
    {
        $expected = collect(ModuleRegistry::all())->flatMap(fn ($m) => collect($m['screens'])->flatMap(
            fn ($s) => collect([...ModuleRegistry::CRUD, ...($s['extras'] ?? [])])->map(fn ($a) => ModuleRegistry::slug($m['slug'], $s['slug'], $a))
        ));

        $this->assertEqualsCanonicalizing($expected->all(), Permission::pluck('slug')->all());
    }

    public function test_deactivated_users_cannot_sign_in(): void
    {
        $user = $this->userWithRole('admin');
        $user->update(['status' => 'inactive']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_updates_last_login_and_writes_an_audit_entry(): void
    {
        $user = $this->userWithRole('admin');

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'event' => 'auth.login']);
    }

    public function test_role_changes_are_audited_with_added_and_removed_permissions(): void
    {
        $admin = $this->userWithRole('admin');
        $role = Role::create(['name' => 'Temp', 'slug' => 'temp']);
        $view = Permission::where('slug', 'item.items.view')->value('id');

        $this->actingAs($admin)->put("/modules/acl/role-management/{$role->id}", [
            'name' => 'Temp', 'permission_ids' => [$view],
        ])->assertRedirect();

        $log = AuditLog::where('event', 'role.updated')->latest('id')->first();
        $this->assertSame(['item.items.view'], $log->properties['added']);
    }

    public function test_system_roles_and_roles_in_use_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole('admin');
        $system = Role::where('slug', 'manager')->first();

        $this->actingAs($admin)->delete("/modules/acl/role-management/{$system->id}");
        $this->assertNotNull($system->fresh());
    }

    /** BASELINE WEAKNESS W1: permissions carry a data scope, but it is always 'all'. */
    public function test_baseline_every_permission_has_scope_all(): void
    {
        $this->assertSame(['all'], Permission::distinct()->pluck('data_scope')->all());
    }

    /** BASELINE WEAKNESS W5: two-factor authentication is not available. */
    public function test_baseline_nobody_has_two_factor_enabled(): void
    {
        $this->assertSame(0, \App\Models\User::whereNotNull('two_factor_confirmed_at')->count());
    }
}
