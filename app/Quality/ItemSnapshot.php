<?php

namespace App\Quality;

use App\Models\Item;

/** Flattens an item and its relations into the plain array the Validator reads (the CQARS "data" row). */
final class ItemSnapshot
{
    private const SCALARS = [
        'name', 'sku', 'barcode', 'type', 'status', 'unit', 'selling_price', 'regular_price', 'purchasing_price', 'vat_rate',
        'warranty_days', 'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'short_description', 'description',
        'meta_title', 'meta_description',
    ];

    public static function of(Item $item): array
    {
        $item->loadMissing(['brand:id,name', 'categories:id,name', 'images', 'specifications']);

        return [
            ...$item->only(self::SCALARS),
            'brand' => $item->brand?->name,
            'categories' => $item->categories->pluck('name')->all(),
            'key_features' => $item->key_features ?? [],
            'images' => $item->images->pluck('alt_text')->all(),
            'specifications' => $item->specifications->map->only('label', 'value')->all(),
            'available_in_ecommerce' => $item->available_in_ecommerce ? 'yes' : 'no',
        ];
    }
}
