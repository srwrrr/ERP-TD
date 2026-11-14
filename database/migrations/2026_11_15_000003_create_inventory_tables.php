<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BASELINE (v0) inventory, mirroring the existing ERP:
 *  - warehouses
 *  - `stocks`: a MUTABLE quantity per warehouse/item (no ledger → weakness W-ledger)
 *  - stock adjustments that apply immediately (no approval)
 *  - transfers with status flow, serial numbers
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->string('address')->nullable();
            $t->string('city')->nullable();
            $t->string('phone')->nullable();
            $t->string('manager_name')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::create('stocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $t->integer('quantity')->default(0);
            $t->timestamps();
            $t->unique(['warehouse_id', 'item_id', 'item_variant_id']);
        });

        Schema::create('stock_adjustments', function (Blueprint $t) {
            $t->id();
            $t->string('reference_number')->unique();
            $t->foreignId('warehouse_id')->constrained();
            $t->string('reason', 40);   // damage | loss | found | correction | other
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('stock_adjustment_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('item_variant_id')->nullable()->constrained();
            $t->integer('quantity_change');   // positive adds, negative removes
        });

        Schema::create('stock_movements', function (Blueprint $t) {   // transfers between warehouses
            $t->id();
            $t->string('reference_number')->unique();
            $t->string('movement_type', 20)->default('transfer');
            $t->string('status', 20)->default('pending');  // pending | approved | in_transit | completed | cancelled
            $t->text('notes')->nullable();
            $t->foreignId('source_warehouse_id')->constrained('warehouses');
            $t->foreignId('destination_warehouse_id')->constrained('warehouses');
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('shipped_at')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('stock_movement_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_movement_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('item_variant_id')->nullable()->constrained();
            $t->unsignedInteger('quantity');
        });

        Schema::create('serial_numbers', function (Blueprint $t) {
            $t->id();
            $t->string('serial_number');
            $t->foreignId('item_id')->constrained();
            $t->foreignId('item_variant_id')->nullable()->constrained();
            $t->foreignId('warehouse_id')->nullable()->constrained();
            $t->string('status', 20)->default('in_stock');  // in_stock | sold | in_rma | scrapped
            $t->decimal('cost', 14, 2)->nullable();
            $t->date('purchase_date')->nullable();
            $t->date('warranty_expiry')->nullable();
            $t->string('notes')->nullable();
            $t->timestamps();
            $t->unique(['item_id', 'serial_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_numbers');
        Schema::dropIfExists('stock_movement_items');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_adjustment_items');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('stocks');
        Schema::dropIfExists('warehouses');
    }
};
