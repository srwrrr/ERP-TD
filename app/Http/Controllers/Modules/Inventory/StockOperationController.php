<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Warehouse-to-warehouse transfers.
 * Flow: pending → approved → in_transit (stock leaves source) → completed (stock reaches destination).
 * BASELINE: no separation of duties — the requester may also approve their own transfer.
 */
class StockOperationController extends Controller
{
    public function index(Request $request): Response
    {
        $ids = $request->user()->accessibleWarehouseIds();

        $movements = StockMovement::query()
            ->with(['source:id,name', 'destination:id,name', 'requester:id,name'])
            ->withCount('items')->withSum('items as total_quantity', 'quantity')
            ->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w
                ->whereIn('source_warehouse_id', $ids)->orWhereIn('destination_warehouse_id', $ids)))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(15)->withQueryString();

        $count = fn (string $status) => StockMovement::where('status', $status)
            ->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w
                ->whereIn('source_warehouse_id', $ids)->orWhereIn('destination_warehouse_id', $ids)))->count();

        return Inertia::render('inventory/operations/Index', [
            'movements' => $movements->through(fn (StockMovement $m) => [
                'id' => $m->id, 'reference' => $m->reference_number, 'status' => $m->status,
                'source' => $m->source->name, 'destination' => $m->destination->name,
                'lines' => $m->items_count, 'quantity' => (int) $m->total_quantity,
                'requested_by' => $m->requester?->name, 'at' => $m->created_at->toIso8601String(),
            ]),
            'aggregates' => [
                'pending' => $count('pending'), 'approved' => $count('approved'),
                'in_transit' => $count('in_transit'), 'completed' => $count('completed'),
            ],
            'filters' => $request->only('status'),
        ]);
    }

    public function create(Request $request): Response
    {
        $ids = $request->user()->accessibleWarehouseIds();

        return Inertia::render('inventory/operations/Create', [
            'sources' => Warehouse::where('is_active', true)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get(['id', 'name', 'code']),
            'destinations' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'items' => Item::where('is_track_inventory', true)->with('variants:id,item_id,name,sku')->orderBy('name')->get(['id', 'name', 'sku'])
                ->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'sku' => $i->sku, 'variants' => $i->variants->map->only('id', 'name', 'sku')]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $ids = $request->user()->accessibleWarehouseIds();

        $data = $request->validate([
            'source_warehouse_id' => ['required', 'exists:warehouses,id', fn ($a, $v, $fail) => $ids !== null && ! in_array((int) $v, $ids, true) ? $fail('You do not have access to this warehouse.') : null],
            'destination_warehouse_id' => ['required', 'exists:warehouses,id', 'different:source_warehouse_id'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.item_variant_id' => ['nullable', 'exists:item_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $movement = DB::transaction(function () use ($data, $request) {
            $m = StockMovement::create([
                'reference_number' => StockService::reference('TRF', 'stock_movements'),
                'source_warehouse_id' => $data['source_warehouse_id'],
                'destination_warehouse_id' => $data['destination_warehouse_id'],
                'notes' => $data['notes'] ?? null, 'requested_by' => $request->user()->id,
            ]);
            $m->items()->createMany($data['items']);

            return $m;
        });

        AuditLog::record('transfer.requested', $movement, "Transfer {$movement->reference_number} requested");

        return to_route('inventory.operations.show', $movement)->with('success', 'Transfer requested.');
    }

    public function show(Request $request, StockMovement $movement): Response
    {
        $movement->load(['source:id,name', 'destination:id,name', 'requester:id,name', 'items.item:id,name,sku', 'items.variant:id,name']);

        return Inertia::render('inventory/operations/Show', [
            'movement' => [
                ...$movement->only('id', 'status', 'notes'), 'reference' => $movement->reference_number,
                'source' => $movement->source->name, 'destination' => $movement->destination->name,
                'requested_by' => $movement->requester?->name,
                'approved_at' => $movement->approved_at?->toIso8601String(),
                'shipped_at' => $movement->shipped_at?->toIso8601String(),
                'received_at' => $movement->received_at?->toIso8601String(),
                'items' => $movement->items->map(fn ($l) => [
                    'item' => $l->item->name, 'sku' => $l->item->sku, 'variant' => $l->variant?->name, 'quantity' => $l->quantity,
                ]),
            ],
            'can' => [
                'approve' => $request->user()->hasPermission('inventory.stock-operations.approve'),
                'ship' => $request->user()->hasPermission('inventory.stock-operations.ship'),
                'receive' => $request->user()->hasPermission('inventory.stock-operations.receive'),
                'cancel' => $request->user()->hasPermission('inventory.stock-operations.cancel'),
            ],
        ]);
    }

    public function approve(Request $request, StockMovement $movement): RedirectResponse
    {
        if ($movement->status !== 'pending') {
            return back()->with('error', 'Only pending transfers can be approved.');
        }

        $movement->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        AuditLog::record('transfer.approved', $movement, "Transfer {$movement->reference_number} approved");

        return back()->with('success', 'Transfer approved.');
    }

    public function ship(StockMovement $movement, StockService $stock): RedirectResponse
    {
        if ($movement->status !== 'approved') {
            return back()->with('error', 'Only approved transfers can be shipped.');
        }

        DB::transaction(function () use ($movement, $stock) {
            foreach ($movement->items as $l) {
                $stock->change($movement->source_warehouse_id, $l->item_id, $l->item_variant_id, -$l->quantity, 'transfer_out', $movement);
            }
            $movement->update(['status' => 'in_transit', 'shipped_at' => now()]);
        });

        AuditLog::record('transfer.shipped', $movement, "Transfer {$movement->reference_number} shipped");

        return back()->with('success', 'Transfer shipped. Stock has left the source warehouse.');
    }

    public function receive(Request $request, StockMovement $movement, StockService $stock): RedirectResponse
    {
        if ($movement->status !== 'in_transit') {
            return back()->with('error', 'Only in-transit transfers can be received.');
        }

        DB::transaction(function () use ($movement, $stock, $request) {
            foreach ($movement->items as $l) {
                $stock->change($movement->destination_warehouse_id, $l->item_id, $l->item_variant_id, $l->quantity, 'transfer_in', $movement);
            }
            $movement->update(['status' => 'completed', 'received_at' => now(), 'received_by' => $request->user()->id]);
        });

        AuditLog::record('transfer.received', $movement, "Transfer {$movement->reference_number} received");

        return back()->with('success', 'Transfer received into the destination warehouse.');
    }

    public function cancel(StockMovement $movement, StockService $stock): RedirectResponse
    {
        if (! in_array($movement->status, ['pending', 'approved', 'in_transit'], true)) {
            return back()->with('error', 'This transfer can no longer be cancelled.');
        }

        DB::transaction(function () use ($movement, $stock) {
            if ($movement->status === 'in_transit') { // return goods to the source
                foreach ($movement->items as $l) {
                    $stock->change($movement->source_warehouse_id, $l->item_id, $l->item_variant_id, $l->quantity, 'transfer_cancel', $movement);
                }
            }
            $movement->update(['status' => 'cancelled']);
        });

        AuditLog::record('transfer.cancelled', $movement, "Transfer {$movement->reference_number} cancelled");

        return back()->with('success', 'Transfer cancelled.');
    }
}
