<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Item;
use App\Models\Stock;
use App\Models\StockMovement;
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

        $lowStock = $canInventory
            ? Item::query()->where('is_track_inventory', true)
                ->withSum(['stocks as on_hand' => fn ($q) => $q->when($ids !== null, fn ($w) => $w->whereIn('warehouse_id', $ids))], 'quantity')
                ->get()->filter(fn ($i) => (int) $i->on_hand <= $i->reorder_level)
                ->sortBy('on_hand')->take(6)
                ->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'sku' => $i->sku, 'on_hand' => (int) $i->on_hand, 'reorder_level' => $i->reorder_level])
                ->values()
            : [];

        return Inertia::render('Dashboard', [
            'cards' => $canInventory ? [
                'items' => Item::count(),
                'units' => (int) $stocks()->sum('quantity'),
                'low_stock' => count($lowStock),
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
