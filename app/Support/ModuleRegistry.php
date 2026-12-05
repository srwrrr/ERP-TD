<?php

namespace App\Support;

/**
 * Single source of truth for modules, screens (sub-modules) and their permission actions.
 * Permission slugs follow `module.screen.action` (e.g. `inventory.stock-adjustments.create`).
 *
 * Every screen gets the four CRUD actions; `extras` adds screen-specific actions
 * such as approve / export / ship / receive.
 */
class ModuleRegistry
{
    public const CRUD = ['view', 'create', 'update', 'delete'];

    /** @return array<int, array{name:string, slug:string, icon:string, screens: array<int, array{name:string, slug:string, extras?:array<int,string>}>}> */
    public static function all(): array
    {
        return [
            [
                'name' => 'ACL', 'slug' => 'acl', 'icon' => 'shield',
                'screens' => [
                    ['name' => 'Role Management', 'slug' => 'role-management'],
                    ['name' => 'User Management', 'slug' => 'user-management', 'extras' => ['reset-password']],
                    ['name' => 'Audit Logs', 'slug' => 'audit-logs', 'extras' => ['export']],
                    ['name' => 'Approval Policies', 'slug' => 'approval-policies', 'actions' => ['view', 'update']],
                ],
            ],
            [
                'name' => 'Item', 'slug' => 'item', 'icon' => 'package',
                'screens' => [
                    ['name' => 'Category', 'slug' => 'category'],
                    ['name' => 'Brand', 'slug' => 'brand'],
                    ['name' => 'Items', 'slug' => 'items', 'extras' => ['export', 'import', 'approve', 'publish-direct']],
                    ['name' => 'Units', 'slug' => 'units'],
                    ['name' => 'Attribute Sets', 'slug' => 'attribute-sets'],
                    ['name' => 'Specification Templates', 'slug' => 'specification-templates'],
                    // Item Quality (CQARS port). "run" = full re-check of the catalogue.
                    ['name' => 'Quality Dashboard', 'slug' => 'quality-dashboard', 'actions' => ['view', 'export']],
                    ['name' => 'Quality Rules', 'slug' => 'quality-rules', 'extras' => ['run']],
                    ['name' => 'Quality Issues', 'slug' => 'quality-issues', 'actions' => ['view', 'update']],
                ],
            ],
            [
                'name' => 'Inventory', 'slug' => 'inventory', 'icon' => 'warehouse',
                'screens' => [
                    ['name' => 'Stock Summary', 'slug' => 'stock-summary', 'extras' => ['export']],
                    ['name' => 'Warehouses', 'slug' => 'warehouses'],
                    ['name' => 'Stock Adjustments', 'slug' => 'stock-adjustments'],
                    ['name' => 'Stock Operations', 'slug' => 'stock-operations', 'extras' => ['approve', 'ship', 'receive', 'cancel']],
                    ['name' => 'Serial Numbers', 'slug' => 'serial-numbers', 'extras' => ['export']],
                    // Append-only: the only action that makes sense is viewing (and the integrity check).
                    ['name' => 'Stock Ledger', 'slug' => 'stock-ledger', 'actions' => ['view']],
                ],
            ],
            [
                'name' => 'Customer', 'slug' => 'customer', 'icon' => 'users',
                'screens' => [
                    ['name' => 'Customers', 'slug' => 'customers', 'extras' => ['export']],
                    ['name' => 'Customer Types', 'slug' => 'customer-types'],
                ],
            ],
            [
                'name' => 'Sale', 'slug' => 'sale', 'icon' => 'receipt',
                'screens' => [
                    ['name' => 'Direct Invoice', 'slug' => 'direct-invoices', 'extras' => ['cancel', 'export']],
                    ['name' => 'Returns & Refunds', 'slug' => 'returns', 'extras' => ['approve', 'approve-high', 'reject']],
                ],
            ],
            [
                'name' => 'Purchase', 'slug' => 'purchase', 'icon' => 'shopping-cart',
                'screens' => [
                    ['name' => 'Suppliers', 'slug' => 'suppliers'],
                    ['name' => 'Requisition', 'slug' => 'requisitions', 'extras' => ['approve', 'reject']],
                    ['name' => 'Order', 'slug' => 'orders', 'extras' => ['approve', 'receive', 'cancel']],
                    ['name' => 'Receipt', 'slug' => 'receipts'],
                ],
            ],
            [
                'name' => 'POS', 'slug' => 'pos', 'icon' => 'monitor',
                'screens' => [
                    ['name' => 'Outlets', 'slug' => 'outlets'],
                    ['name' => 'Counter Setup', 'slug' => 'counters'],
                    ['name' => 'Counter Sessions', 'slug' => 'sessions', 'extras' => ['close']],
                    ['name' => 'POS Terminal', 'slug' => 'terminal'],
                    ['name' => 'End of Day', 'slug' => 'end-of-day'],
                ],
            ],
        ];
    }

    /** Actions a screen offers: CRUD + extras, unless it lists its own `actions`. */
    public static function actions(array $screen): array
    {
        return $screen['actions'] ?? [...self::CRUD, ...($screen['extras'] ?? [])];
    }

    /** Human label for a permission action. */
    public static function actionLabel(string $action): string
    {
        return ucfirst(str_replace('-', ' ', $action));
    }

    public static function slug(string $module, string $screen, string $action): string
    {
        return "{$module}.{$screen}.{$action}";
    }
}
