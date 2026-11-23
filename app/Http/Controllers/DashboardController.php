<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Item;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Support\CatalogCounts;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $ids = $user->accessibleWarehouseIds();
        $stocks = fn () => Stock::query()->when($ids !== null, fn ($q) => $q->whereIn('warehouse_id', $ids));

        $canInventory = $user->hasPermission('inventory.stock-summary.view');

        // FR-Q10: counts come from CatalogCounts, the same source as the Items and Stock Summary pages. (The old card
        // counted the 6-row list below, so it could never show more than 6.)
        $lowStock = $canInventory ? CatalogCounts::reorderList($ids) : [];
        $stock = $canInventory ? CatalogCounts::stock($ids) : null;

        return Inertia::render('Dashboard', [
            'cards' => $canInventory ? [
                'items' => Item::count(),
                'units' => (int) $stocks()->sum('quantity'),
                'low_stock' => $stock['low_stock'],
                'out_of_stock' => $stock['out_of_stock'],
                'open_transfers' => StockMovement::whereIn('status', ['pending', 'approved', 'in_transit'])
                    ->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('source_warehouse_id', $ids)->orWhereIn('destination_warehouse_id', $ids)))
                    ->count(),
            ] : null,
            'lowStock' => $lowStock,
            'recent' => $user->hasPermission('acl.audit-logs.view')
                ? AuditLog::with('user:id,name')->latest('id')->take(8)->get()->map(fn ($l) => [
                    'id' => $l->id, 'description' => $l->description ?? $l->event, 'user' => $l->user?->name,
                    'at' => $l->created_at->toIso8601String(),
                ])
                : [],
        ]);
    }
}
