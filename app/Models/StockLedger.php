<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** One immutable stock movement. Rows are only ever inserted (enforced by a database trigger). */
class StockLedger extends Model
{
    protected $table = 'stock_ledger';

    public const UPDATED_AT = null;

    protected $guarded = [];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class, 'item_variant_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Integrity check. Returns every warehouse/item/variant where the stock table disagrees with the ledger,
     * or where the ledger's own running balance is broken. Empty = the books are consistent.
     *
     * @return array<int, array<string,mixed>>
     */
    public static function discrepancies(): array
    {
        // coalesce(variant, 0) because FULL JOIN needs a hashable condition and NULL never equals NULL.
        $mismatch = DB::select(<<<'SQL'
            SELECT COALESCE(s.warehouse_id, l.warehouse_id) AS warehouse_id, COALESCE(s.item_id, l.item_id) AS item_id,
                   NULLIF(COALESCE(s.item_variant_id, l.item_variant_id, 0), 0) AS item_variant_id,
                   COALESCE(s.quantity, 0) AS on_hand, COALESCE(l.total, 0) AS ledger_total, 'quantity_mismatch' AS problem
            FROM stocks s
            FULL JOIN (SELECT warehouse_id, item_id, COALESCE(item_variant_id, 0) AS v, item_variant_id, SUM(delta) AS total
                       FROM stock_ledger GROUP BY warehouse_id, item_id, item_variant_id) l
              ON l.warehouse_id = s.warehouse_id AND l.item_id = s.item_id AND l.v = COALESCE(s.item_variant_id, 0)
            WHERE COALESCE(s.quantity, 0) <> COALESCE(l.total, 0)
        SQL);

        // Each row's balance_after must equal the previous balance plus its delta (detects gaps or tampering).
        $broken = DB::select(<<<'SQL'
            SELECT warehouse_id, item_id, item_variant_id, id AS ledger_id, balance_after AS on_hand,
                   (prev + delta) AS ledger_total, 'broken_running_balance' AS problem
            FROM (SELECT *, COALESCE(LAG(balance_after) OVER (PARTITION BY warehouse_id, item_id, COALESCE(item_variant_id, 0) ORDER BY id), 0) AS prev
                  FROM stock_ledger) x
            WHERE balance_after <> prev + delta
        SQL);

        return array_map(fn ($r) => (array) $r, [...$mismatch, ...$broken]);
    }
}
