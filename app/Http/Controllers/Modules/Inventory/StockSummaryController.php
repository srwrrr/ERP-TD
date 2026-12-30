<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Item;
use App\Models\Stock;
use App\Models\Warehouse;
use App\Support\CatalogCounts;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StockSummaryController extends Controller
{
    public function index(Request $request): Response
    {
        $ids = $request->user()->accessibleWarehouseIds();

        $warehouses = Warehouse::query()
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);

        $scope = fn ($q) => $q->when($ids !== null, fn ($w) => $w->whereIn('warehouse_id', $ids));

        $items = Item::query()
            ->where('is_track_inventory', true)
            ->with(['brand:id,name', 'variants:id,item_id,name,sku', 'stocks' => $scope])
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', "%{$s}%")->orWhere('sku', 'ilike', "%{$s}%")))
            ->when($request->input('brand_id'), fn ($q, $b) => $q->where('brand_id', $b))
            ->orderBy('name')->paginate(15)->withQueryString();

        $rows = $items->through(function (Item $i) use ($warehouses) {
            $byWarehouse = fn ($stocks) => $warehouses->mapWithKeys(
                fn ($w) => [$w->id => (int) $stocks->where('warehouse_id', $w->id)->sum('quantity')]
            );
            $total = (int) $i->stocks->sum('quantity');

            return [
                'id' => $i->id, 'name' => $i->name, 'sku' => $i->sku, 'brand' => $i->brand?->name,
                'reorder_level' => $i->reorder_level, 'total' => $total, 'low' => $total <= $i->reorder_level,
                'by_warehouse' => $byWarehouse($i->stocks),
                'variants' => $i->variants->map(fn ($v) => [
                    'id' => $v->id, 'name' => $v->name, 'sku' => $v->sku,
                    'by_warehouse' => $byWarehouse($i->stocks->where('item_variant_id', $v->id)),
                    'total' => (int) $i->stocks->where('item_variant_id', $v->id)->sum('quantity'),
                ]),
            ];
        });

        $stockQuery = $scope(Stock::query());

        return Inertia::render('inventory/stock-summary/Index', [
            'rows' => $rows,
            'warehouses' => $warehouses,
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'totals' => [
                'units' => (int) (clone $stockQuery)->sum('quantity'),
                'out_of_stock_lines' => (clone $stockQuery)->where('quantity', 0)->count(),
                // FR-Q10: item-level counts from the shared source, so they match the Dashboard and Items page.
                ...CatalogCounts::stock($ids),
            ],
            'filters' => $request->only('search', 'brand_id'),
        ]);
    }
}
