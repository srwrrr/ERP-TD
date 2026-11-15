<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Http\Controllers\Controller;
use App\Models\StockLedger;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Read-only view of every stock movement, plus the ledger-vs-stock integrity check (improvement I-2). */
class StockLedgerController extends Controller
{
    public const TYPES = ['opening', 'purchase_receipt', 'sale', 'sale_cancel', 'sale_return', 'adjustment', 'transfer_out', 'transfer_in', 'transfer_cancel'];

    public function index(Request $request): Response
    {
        $ids = $request->user()->accessibleWarehouseIds();

        $entries = StockLedger::query()->with(['item:id,name,sku', 'variant:id,name', 'warehouse:id,name', 'user:id,name'])
            ->when($ids !== null, fn ($q) => $q->whereIn('warehouse_id', $ids))
            ->when($request->input('warehouse_id'), fn ($q, $w) => $q->where('warehouse_id', $w))
            ->when($request->input('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->whereHas('item', fn ($i) => $i->where('name', 'ilike', "%{$s}%")->orWhere('sku', 'ilike', "%{$s}%")))
            ->latest('id')->paginate(25)->withQueryString();

        $problems = StockLedger::discrepancies();

        return Inertia::render('inventory/ledger/Index', [
            'entries' => $entries->through(fn (StockLedger $e) => [
                'id' => $e->id, 'at' => $e->created_at->toIso8601String(), 'warehouse' => $e->warehouse?->name ?? "#{$e->warehouse_id}",
                'item' => $e->item?->name ?? "#{$e->item_id}", 'sku' => $e->item?->sku, 'variant' => $e->variant?->name,
                'delta' => $e->delta, 'balance' => $e->balance_after, 'type' => $e->type,
                'reference' => $e->reference_type ? "{$e->reference_type} #{$e->reference_id}" : null, 'by' => $e->user?->name,
            ]),
            'integrity' => ['ok' => $problems === [], 'problems' => array_slice($problems, 0, 20), 'count' => count($problems)],
            'warehouses' => Warehouse::when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get(['id', 'name']),
            'types' => self::TYPES,
            'filters' => $request->only('search', 'warehouse_id', 'type'),
        ]);
    }
}
