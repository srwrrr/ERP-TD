<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\StockAdjustment;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StockAdjustmentController extends Controller
{
    public const REASONS = ['damage', 'loss', 'found', 'correction', 'other'];

    public function index(Request $request): Response
    {
        $user = $request->user();

        $adjustments = StockAdjustment::query()
            ->with(['warehouse:id,name', 'creator:id,name'])->withCount('items')
            ->withSum('items as net_change', 'quantity_change')
            ->tap(fn ($q) => $user->scopeQuery($q, 'inventory.stock-adjustments.view'))
            ->when($request->input('warehouse_id'), fn ($q, $w) => $q->where('warehouse_id', $w))
            ->when($request->input('reason'), fn ($q, $r) => $q->where('reason', $r))
            ->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('inventory/adjustments/Index', [
            'adjustments' => $adjustments->through(fn (StockAdjustment $a) => [
                'id' => $a->id, 'reference' => $a->reference_number, 'warehouse' => $a->warehouse->name,
                'reason' => $a->reason, 'lines' => $a->items_count, 'net_change' => (int) $a->net_change,
                'by' => $a->creator?->name, 'at' => $a->created_at->toIso8601String(), 'notes' => $a->notes,
            ]),
            'warehouses' => $this->warehouses($request),
            'reasons' => self::REASONS,
            'filters' => $request->only('warehouse_id', 'reason'),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('inventory/adjustments/Create', [
            'warehouses' => $this->warehouses($request),
            'items' => $this->itemOptions(),
            'reasons' => self::REASONS,
        ]);
    }

    /** BASELINE: the adjustment is applied to stock immediately, with no approval step. */
    public function store(Request $request, StockService $stock): RedirectResponse
    {
        $ids = $request->user()->accessibleWarehouseIds();

        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id', fn ($a, $v, $fail) => $ids !== null && ! in_array((int) $v, $ids, true) ? $fail('You do not have access to this warehouse.') : null],
            'reason' => ['required', Rule::in(self::REASONS)],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.item_variant_id' => ['nullable', 'exists:item_variants,id'],
            'items.*.quantity_change' => ['required', 'integer', 'not_in:0'],
        ]);

        $adjustment = DB::transaction(function () use ($data, $request, $stock) {
            $adjustment = StockAdjustment::create([
                'reference_number' => StockService::reference('ADJ', 'stock_adjustments'),
                'warehouse_id' => $data['warehouse_id'], 'reason' => $data['reason'],
                'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id,
            ]);

            foreach ($data['items'] as $line) {
                $adjustment->items()->create($line);
                $stock->change((int) $data['warehouse_id'], (int) $line['item_id'], $line['item_variant_id'] ?? null, (int) $line['quantity_change'], 'adjustment', $adjustment);
            }

            return $adjustment;
        });

        AuditLog::record('stock.adjusted', $adjustment, "Stock adjustment {$adjustment->reference_number}", [
            'warehouse_id' => $adjustment->warehouse_id, 'lines' => count($data['items']),
        ]);

        return to_route('inventory.adjustments.index')->with('success', "Adjustment {$adjustment->reference_number} applied.");
    }

    private function warehouses(Request $request)
    {
        $ids = $request->user()->accessibleWarehouseIds();

        return Warehouse::where('is_active', true)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('name')->get(['id', 'name', 'code']);
    }

    private function itemOptions()
    {
        return Item::where('is_track_inventory', true)->with('variants:id,item_id,name,sku')
            ->orderBy('name')->get(['id', 'name', 'sku'])
            ->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'sku' => $i->sku,
                'variants' => $i->variants->map->only('id', 'name', 'sku')]);
    }
}
