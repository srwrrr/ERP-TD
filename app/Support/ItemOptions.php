<?php

namespace App\Support;

use App\Models\Item;
use App\Models\Stock;

/** Item picker data for sale and purchase forms. */
class ItemOptions
{
    /**
     * @param  'sale'|'purchase'  $mode  which price to offer as the default
     * @return array<int, array<string,mixed>>
     */
    public static function all(string $mode = 'sale'): array
    {
        return Item::query()->where('status', 'active')->with('variants:id,item_id,name,sku,selling_price,purchasing_price,barcode,is_active')
            ->orderBy('name')->get(['id', 'name', 'sku', 'barcode', 'selling_price', 'purchasing_price', 'is_serialized', 'has_variants'])
            ->map(fn (Item $i) => [
                'id' => $i->id, 'name' => $i->name, 'sku' => $i->sku, 'barcode' => $i->barcode, 'has_variants' => $i->has_variants,
                'price' => (float) ($mode === 'sale' ? $i->selling_price : $i->purchasing_price),
                'variants' => $i->variants->where('is_active', true)->map(fn ($v) => [
                    'id' => $v->id, 'name' => $v->name, 'sku' => $v->sku, 'barcode' => $v->barcode,
                    'price' => (float) ($mode === 'sale' ? ($v->selling_price ?? $i->selling_price) : ($v->purchasing_price ?? $i->purchasing_price)),
                ])->values(),
            ])->all();
    }

    /** "warehouseId:itemId:variantId|0" => quantity, restricted to the given warehouses (null = all). */
    public static function stockMap(?array $warehouseIds): array
    {
        return Stock::query()->when($warehouseIds !== null, fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->get(['warehouse_id', 'item_id', 'item_variant_id', 'quantity'])
            ->mapWithKeys(fn ($s) => ["{$s->warehouse_id}:{$s->item_id}:".($s->item_variant_id ?? 0) => $s->quantity])->all();
    }
}
