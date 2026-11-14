<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** BASELINE (v0) customers, invoices, payments and sale returns, modelled on the existing ERP's Customer and Sale modules. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_types', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('slug')->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_type_id')->nullable()->constrained()->nullOnDelete();
            $t->string('customer_code')->unique();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('phone_normalized', 20)->nullable()->index();  // +8801XXXXXXXXX, the match key
            $t->string('address')->nullable();
            $t->string('bin', 30)->nullable();                         // VAT registration number
            $t->decimal('credit_limit', 14, 2)->default(0);
            $t->decimal('current_balance', 14, 2)->default(0);        // amount the customer owes
            $t->string('status', 20)->default('active');
            $t->boolean('is_walk_in')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->string('invoice_number')->unique();
            $t->date('sale_date');
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('pos_session_id')->nullable()->index();   // set when sold at a POS counter
            $t->string('source', 20)->default('direct');                     // direct | pos
            $t->string('status', 20)->default('approved');                   // approved | cancelled
            $t->string('payment_status', 20)->default('unpaid');             // unpaid | partial | paid
            $t->decimal('subtotal', 14, 2)->default(0);
            $t->decimal('discount', 14, 2)->default(0);
            $t->decimal('grand_total', 14, 2)->default(0);
            $t->decimal('paid_amount', 14, 2)->default(0);
            $t->decimal('due_amount', 14, 2)->default(0);
            $t->boolean('is_cod')->default(false);
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['sale_date', 'branch_id']);
        });

        Schema::create('invoice_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('item_variant_id')->nullable()->constrained();
            $t->unsignedInteger('quantity');
            $t->decimal('unit_price', 14, 2);
            $t->decimal('unit_cost', 14, 2)->default(0);       // cost at time of sale, for margin reports
            $t->decimal('discount', 14, 2)->default(0);
            $t->decimal('line_total', 14, 2);
            $t->unsignedInteger('returned_quantity')->default(0);
        });

        Schema::create('invoice_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->string('method', 20);   // cash | card | mobile | bank
            $t->decimal('amount', 14, 2);
            $t->string('reference')->nullable();
            $t->timestamp('paid_at')->useCurrent();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sale_returns', function (Blueprint $t) {
            $t->id();
            $t->string('return_number')->unique();
            $t->foreignId('invoice_id')->constrained();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->string('status', 20)->default('pending');   // pending | approved | rejected
            $t->string('reason', 40);
            $t->decimal('refund_amount', 14, 2)->default(0);
            $t->text('notes')->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('sale_return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_item_id')->constrained();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('item_variant_id')->nullable()->constrained();
            $t->unsignedInteger('quantity');
            $t->decimal('amount', 14, 2);
        });
    }

    public function down(): void
    {
        foreach (['sale_return_items', 'sale_returns', 'invoice_payments', 'invoice_items', 'invoices', 'customers', 'customer_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
