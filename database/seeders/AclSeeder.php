<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SubModule;
use App\Models\User;
use App\Support\ModuleRegistry;
use Illuminate\Database\Seeder;

/** Modules, screens, permissions, roles, branches and demo users (synthetic data only). */
class AclSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedModulesAndPermissions();
        $this->seedBranches();
        $this->seedRoles();
        $this->seedApprovalPolicies();
        $this->seedUsers();
    }

    private function seedModulesAndPermissions(): void
    {
        foreach (ModuleRegistry::all() as $mi => $m) {
            $module = Module::updateOrCreate(['slug' => $m['slug']], [
                'name' => $m['name'], 'icon' => $m['icon'],
                'url' => "/modules/{$m['slug']}/{$m['screens'][0]['slug']}", 'sort_order' => $mi,
            ]);

            foreach ($m['screens'] as $si => $s) {
                $sub = SubModule::updateOrCreate(['module_id' => $module->id, 'slug' => $s['slug']], [
                    'name' => $s['name'], 'url' => "/modules/{$m['slug']}/{$s['slug']}", 'sort_order' => $si,
                ]);

                foreach (ModuleRegistry::actions($s) as $action) {
                    Permission::updateOrCreate(
                        ['slug' => ModuleRegistry::slug($m['slug'], $s['slug'], $action)],
                        [
                            'module_id' => $module->id, 'sub_module_id' => $sub->id,
                            'name' => ModuleRegistry::actionLabel($action).' '.$s['name'],
                            'action' => $action,
                        ],
                    );
                }
            }
        }
    }

    private function seedBranches(): void
    {
        foreach ([
            ['Head Office', 'HO', true], ['Flagship Store', 'FS', false], ['Uttara Branch', 'UT', false],
        ] as [$name, $code, $main]) {
            Branch::updateOrCreate(['code' => $code], ['name' => $name, 'is_main' => $main]);
        }
    }

    private function seedRoles(): void
    {
        $all = Permission::pluck('id', 'slug');
        $pick = fn (callable $f) => $all->filter(fn ($id, $slug) => $f($slug))->values()->all();
        // Publishing without a second approver is granted only to website moderators, never by a wildcard.
        $direct = 'item.items.publish-direct';

        $roles = [
            ['Administrator', 'admin', 'Full access to every module', true, true, fn () => $pick(fn ($s) => $s !== $direct)],
            ['Manager', 'manager', 'Manage catalog, stock, sales, purchasing and POS', true, false,
                fn () => $pick(fn ($s) => (preg_match('/^(item|inventory|customer|sale|purchase|pos)\./', $s) === 1 && $s !== $direct)
                    || $s === 'acl.audit-logs.view' || $s === 'acl.user-management.view')],
            ['Website Moderator', 'website-moderator', 'Builds item pages and publishes them to the website without a second approval', false, false,
                fn () => $pick(fn ($s) => (str_starts_with($s, 'item.') && $s !== 'item.items.approve' && ! preg_match('/^item\.quality-rules\.(create|update|delete)$/', $s))
                    || $s === 'inventory.stock-summary.view')],
            ['Staff', 'staff', 'Regular staff with limited access', true, false,
                fn () => $pick(fn ($s) => str_ends_with($s, '.view') && preg_match('/^(item|inventory|customer|sale|purchase)\./', $s) === 1)],
            ['Cashier', 'cashier', 'Rings up sales at a POS counter', false, false,
                fn () => $pick(fn ($s) => str_starts_with($s, 'pos.terminal.') || str_starts_with($s, 'pos.sessions.')
                    || in_array($s, ['customer.customers.view', 'customer.customers.create', 'sale.direct-invoices.view', 'item.items.view', 'inventory.stock-summary.view'], true))],
            ['Sales Supervisor', 'sales-supervisor', 'Handles sales and returns, but only approves returns up to the policy limit', false, false,
                fn () => $pick(fn ($s) => (preg_match('/^(sale|customer)\./', $s) === 1 && $s !== 'sale.returns.approve-high')
                    || in_array($s, ['item.items.view', 'inventory.stock-summary.view'], true))],
            ['Purchasing', 'purchasing', 'Raises requisitions and purchase orders, receives goods', false, false,
                fn () => $pick(fn ($s) => str_starts_with($s, 'purchase.') || in_array($s, ['item.items.view', 'inventory.stock-summary.view', 'inventory.warehouses.view'], true))],
            ['Warehouse Staff', 'warehouse-staff', 'Receives stock and processes transfers', false, false,
                fn () => $pick(fn ($s) => str_starts_with($s, 'inventory.stock-operations.')
                    || str_starts_with($s, 'inventory.serial-numbers.')
                    || in_array($s, ['inventory.stock-summary.view', 'inventory.warehouses.view', 'item.items.view'], true))],
        ];

        foreach ($roles as [$name, $slug, $desc, $system, $default, $perms]) {
            $role = Role::updateOrCreate(['slug' => $slug], [
                'name' => $name, 'description' => $desc, 'is_system' => $system, 'is_default' => $default,
            ]);
            // Data scope per grant: administrators see everything, cashiers only the invoices they rang up,
            // everyone else the records of their own branches.
            $grants = [];
            foreach ($perms() as $id) {
                $slugOf = $all->search($id);
                $scope = match (true) {
                    $slug === 'admin' => 'all',
                    $slug === 'cashier' && $slugOf === 'sale.direct-invoices.view' => 'own',
                    default => 'branch',
                };
                $grants[$id] = ['data_scope' => $scope];
            }
            $role->permissions()->sync($grants);
        }
    }

    /** Who may approve what, and above which amount the senior tier is needed. */
    private function seedApprovalPolicies(): void
    {
        \App\Models\ApprovalPolicy::updateOrCreate(['action' => 'sale.return'], [
            'label' => 'Sale returns & refunds', 'threshold' => 20000,
            'standard_permission' => 'sale.returns.approve', 'high_permission' => 'sale.returns.approve-high',
        ]);
        // Item Quality: publishing an item needs someone other than its editors (FR-Q7).
        \App\Models\ApprovalPolicy::updateOrCreate(['action' => 'item.publish'], [
            'label' => 'Item publication (website)', 'threshold' => null,
            'standard_permission' => 'item.items.approve', 'high_permission' => null,
        ]);
        // Large selling-price changes (above config quality.price_approval_percent) need a second person (FR-Q7).
        \App\Models\ApprovalPolicy::updateOrCreate(['action' => 'item.price_change'], [
            'label' => 'Large item price change', 'threshold' => null,
            'standard_permission' => 'item.items.approve', 'high_permission' => null,
        ]);
    }

    private function seedUsers(): void
    {
        $roles = Role::pluck('id', 'slug');
        $branches = Branch::pluck('id', 'code');

        $users = [
            ['Demo Admin', 'admin@demo.test', 'admin', true, ['HO', 'FS', 'UT']],
            ['Head Office Manager', 'manager@demo.test', 'manager', false, ['HO']],
            ['Flagship Manager', 'manager.fs@demo.test', 'manager', false, ['FS']],
            ['Uttara Manager', 'manager.ut@demo.test', 'manager', false, ['UT']],
            ['Flagship Warehouse', 'warehouse.fs@demo.test', 'warehouse-staff', false, ['FS']],
            ['Uttara Warehouse', 'warehouse.ut@demo.test', 'warehouse-staff', false, ['UT']],
            ['Flagship Staff', 'staff.fs@demo.test', 'staff', false, ['FS']],
            ['Flagship Supervisor', 'supervisor.fs@demo.test', 'sales-supervisor', false, ['FS']],
            ['Flagship Cashier', 'cashier.fs@demo.test', 'cashier', false, ['FS']],
            ['Uttara Cashier', 'cashier.ut@demo.test', 'cashier', false, ['UT']],
            ['Purchasing Officer', 'purchasing@demo.test', 'purchasing', false, ['HO']],
            ['Website Moderator', 'moderator@demo.test', 'website-moderator', false, ['HO']],
        ];

        foreach ($users as [$name, $email, $role, $full, $codes]) {
            $user = User::updateOrCreate(['email' => $email], [
                'name' => $name, 'password' => 'password', 'role_id' => $roles[$role],
                'status' => 'active', 'has_full_access' => $full, 'email_verified_at' => now(),
            ]);
            $user->branches()->sync(collect($codes)->map(fn ($c) => $branches[$c])->all());
        }
    }
}
