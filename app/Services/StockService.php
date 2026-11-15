<?php

namespace App\Services;

use App\Models\Stock;
use App\Models\StockLedger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * IMPROVEMENT I-2: every change is written to the append-only `stock_ledger` in the same transaction as the
 * `stocks` update. `stocks.quantity` stays as a fast read model; StockLedger::discrepancies() proves it.
 */
class StockService
{
    /**
     * Add (+) or remove (−) quantity and record why. Refuses to go below zero.
     *
     * @param  string  $type  opening | purchase_receipt | sale | sale_cancel | sale_return | adjustment | transfer_out | transfer_in | transfer_cancel
     * @param  Model|null  $reference  the document that caused the change (invoice, receipt, adjustment, transfer...)
     */
    public function change(int $warehouseId, int $itemId, ?int $variantId, int $delta, string $type, ?Model $reference = null): Stock
    {
        return DB::transaction(function () use ($warehouseId, $itemId, $variantId, $delta, $type, $reference) {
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

            StockLedger::create([
                'warehouse_id' => $warehouseId, 'item_id' => $itemId, 'item_variant_id' => $variantId,
                'delta' => $delta, 'balance_after' => $new, 'type' => $type,
                'reference_type' => $reference ? class_basename($reference) : null, 'reference_id' => $reference?->getKey(),
                'user_id' => auth()->id(),
            ]);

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
