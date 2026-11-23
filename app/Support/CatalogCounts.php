<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Item;
use App\Models\Stock;
use Illuminate\Support\Facades\DB;

/**
 * FR-Q10 consistent counts: every summary card about items, stock or brands comes from here, so two screens can never
 * disagree (Sors IC-1: "out of stock" 1,388 on the dashboard vs 121 on the Items page; IC-2: brands "121 total,
 * 15 active, 0 inactive").
 *
 * Definitions (one each, used everywhere):
 *  - stock is counted per ITEM, summed over the warehouses the viewer can see (not per warehouse line);
 *  - out of stock = a stock-tracked item with 0 or less on hand;
 *  - low stock    = a stock-tracked item with more than 0 but no more than its reorder level;
 *  - in stock     = every other stock-tracked item. The three add up to "stock tracked".
 *  - brands: active + inactive = total, computed from one grouped query.
 */
class CatalogCounts
{
    /** @param  list<int>|null  $warehouseIds  null = all warehouses */
    public static function stock(?array $warehouseIds = null): array
    {
        $onHand = Stock::query()->select('item_id', DB::raw('sum(quantity) as on_hand'))
            ->when($warehouseIds !== null, fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->groupBy('item_id');

        $row = Item::query()->where('is_track_inventory', true)
            ->leftJoinSub($onHand, 's', 's.item_id', '=', 'items.id')
            ->selectRaw('count(*) as tracked')
            ->selectRaw('count(*) filter (where coalesce(s.on_hand, 0) <= 0) as out_of_stock')
            ->selectRaw('count(*) filter (where coalesce(s.on_hand, 0) > 0 and coalesce(s.on_hand, 0) <= items.reorder_level) as low_stock')
            ->first();

        $tracked = (int) $row->tracked;
        $out = (int) $row->out_of_stock;
        $low = (int) $row->low_stock;

        return ['tracked' => $tracked, 'out_of_stock' => $out, 'low_stock' => $low, 'in_stock' => $tracked - $out - $low];
    }

    /** Items needing reorder (out of stock or low), most urgent first; the same rule as stock(). */
    public static function reorderList(?array $warehouseIds = null, int $limit = 6): array
    {
        return Item::query()->where('is_track_inventory', true)
            ->withSum(['stocks as on_hand' => fn ($q) => $q->when($warehouseIds !== null, fn ($w) => $w->whereIn('warehouse_id', $warehouseIds))], 'quantity')
            ->get()->filter(fn ($i) => (int) $i->on_hand <= $i->reorder_level)
            ->sortBy('on_hand')->take($limit)
            ->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'sku' => $i->sku, 'on_hand' => (int) $i->on_hand, 'reorder_level' => $i->reorder_level])
            ->values()->all();
    }

    public static function items(): array
    {
        $row = Item::query()
            ->selectRaw('count(*) as total')
            ->selectRaw("count(*) filter (where status = 'active') as active")
            ->selectRaw('count(*) filter (where is_serialized) as serialized')
            ->selectRaw('count(*) filter (where published_at is not null) as live')
            ->selectRaw("count(*) filter (where review_status = 'in_review') as in_review")
            ->first();

        return array_map('intval', $row->only('total', 'active', 'serialized', 'live', 'in_review'));
    }

    public static function brands(): array
    {
        $byState = Brand::query()->select('is_active', DB::raw('count(*) as n'))->groupBy('is_active')->pluck('n', 'is_active');
        $active = (int) ($byState[1] ?? $byState[true] ?? 0);
        $inactive = (int) ($byState[0] ?? $byState[false] ?? 0);

        return ['total' => $active + $inactive, 'active' => $active, 'inactive' => $inactive];
    }
}
