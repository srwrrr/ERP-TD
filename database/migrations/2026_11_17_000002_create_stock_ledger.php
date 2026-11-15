<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IMPROVEMENT I-2 (fixes W-ledger): every stock change becomes an immutable ledger row.
 * `stocks.quantity` is kept as a fast read model, but it can now be proven against SUM(delta).
 * A trigger makes the table append-only at the database level, so not even application code can rewrite history.
 * No foreign keys on purpose: history must outlive a deleted warehouse or item.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_ledger', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('item_id');
            $t->unsignedBigInteger('item_variant_id')->nullable();
            $t->integer('delta');                 // + in, − out
            $t->integer('balance_after');         // running balance of this warehouse/item/variant after the entry
            $t->string('type', 30);               // opening | purchase_receipt | sale | sale_cancel | sale_return | adjustment | transfer_out | transfer_in | transfer_cancel
            $t->string('reference_type', 40)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['warehouse_id', 'item_id', 'item_variant_id']);
            $t->index(['reference_type', 'reference_id']);
            $t->index('created_at');
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION stock_ledger_is_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'stock_ledger is append-only: % is not allowed', TG_OP;
            END;
            $$ LANGUAGE plpgsql;
        SQL);
        DB::unprepared('CREATE TRIGGER stock_ledger_no_update_delete BEFORE UPDATE OR DELETE ON stock_ledger FOR EACH ROW EXECUTE FUNCTION stock_ledger_is_append_only();');
        DB::unprepared('CREATE TRIGGER stock_ledger_no_truncate BEFORE TRUNCATE ON stock_ledger FOR EACH STATEMENT EXECUTE FUNCTION stock_ledger_is_append_only();');

        // Existing stock has no history: record it as an opening balance so the ledger and the stock table agree from day one.
        DB::statement(<<<'SQL'
            INSERT INTO stock_ledger (warehouse_id, item_id, item_variant_id, delta, balance_after, type)
            SELECT warehouse_id, item_id, item_variant_id, quantity, quantity, 'opening' FROM stocks WHERE quantity <> 0
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS stock_ledger_no_truncate ON stock_ledger');
        DB::unprepared('DROP TRIGGER IF EXISTS stock_ledger_no_update_delete ON stock_ledger');
        Schema::dropIfExists('stock_ledger');
        DB::unprepared('DROP FUNCTION IF EXISTS stock_ledger_is_append_only()');
    }
};
