<?php

namespace App\Services;

use App\Models\Stock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * BASELINE stock handling: quantities live in a mutable `stocks` row and are changed in place.
 * There is no movement ledger, so history is only reconstructable from the documents
 * (adjustments / transfers). The improved version replaces this with an append-only ledger.
 */
class StockService
{
    /** Add (+) or remove (−) quantity. Refuses to go below zero. */
    public function change(int $warehouseId, int $itemId, ?int $variantId, int $delta): Stock
    {
        return DB::transaction(function () use ($warehouseId, $itemId, $variantId, $delta) {
            $stock = Stock::query()
                ->where(['warehouse_id' => $warehouseId, 'item_id' => $itemId, 'item_variant_id' => $variantId])
                ->lockForUpdate()
                ->first() ?? Stock::create([
                    'warehouse_id' => $warehouseId, 'item_id' => $itemId, 'item_variant_id' => $variantId, 'quantity' => 0,
                ]);

            $new = $stock->quantity + $delta;

            if ($new < 0) {
                throw ValidationException::withMessages([
                    'items' => "Not enough stock: only {$stock->quantity} available, tried to remove ".abs($delta).'.',
                ]);
            }

            $stock->update(['quantity' => $new]);

            return $stock;
        });
    }

    public function available(int $warehouseId, int $itemId, ?int $variantId): int
    {
        return (int) Stock::query()
            ->where(['warehouse_id' => $warehouseId, 'item_id' => $itemId, 'item_variant_id' => $variantId])
            ->value('quantity');
    }

    /** e.g. ADJ-20261115-0007 */
    public static function reference(string $prefix, string $table): string
    {
        $count = DB::table($table)->whereDate('created_at', today())->count() + 1;

        return sprintf('%s-%s-%04d', $prefix, now()->format('Ymd'), $count);
    }
}
