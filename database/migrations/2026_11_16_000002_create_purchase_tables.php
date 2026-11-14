<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** BASELINE (v0) purchasing: suppliers, requisitions, purchase orders and goods receipts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('supplier_code')->unique();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('address')->nullable();
            $t->string('bin', 30)->nullable();
            $t->string('country', 60)->nullable();
            $t->string('status', 20)->default('active');
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('requisitions', function (Blueprint $t) {
            $t->id();
            $t->string('requisition_number')->unique();
            $t->foreignId('requested_by')->constrained('users');
            $t->foreignId('warehouse_id')->constrained();
            $t->date('required_date')->nullable();
            $t->string('status', 20)->default('pending');   // pending | approved | rejected | ordered
            $t->text('notes')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('requisition_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('requisition_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('item_variant_id')->nullable()->constrained();
            $t->unsignedInteger('quantity');
        });

        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('order_number')->unique();
            $t->foreignId('supplier_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('requisition_id')->nullable()->constrained()->nullOnDelete();
            $t->date('order_date');
            $t->date('expected_date')->nullable();
            $t->string('status', 20)->default('draft');     // draft | approved | partial | received | cancelled
            $t->decimal('total', 14, 2)->default(0);
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('item_variant_id')->nullable()->constrained();
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('received_quantity')->default(0);
            $t->decimal('unit_cost', 14, 2);
        });

        Schema::create('goods_receipts', function (Blueprint $t) {
            $t->id();
            $t->string('receipt_number')->unique();
            $t->foreignId('purchase_order_id')->constrained();
            $t->foreignId('supplier_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('supplier_challan')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('goods_receipt_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_order_item_id')->constrained();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('item_variant_id')->nullable()->constrained();
            $t->unsignedInteger('quantity');
            $t->decimal('unit_cost', 14, 2);
        });
    }

    public function down(): void
    {
        foreach (['goods_receipt_items', 'goods_receipts', 'purchase_order_items', 'purchase_orders', 'requisition_items', 'requisitions', 'suppliers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
