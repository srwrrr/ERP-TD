<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** BASELINE (v0) point of sale: outlets, counters and cash sessions. POS sales are ordinary invoices tied to a session. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('warehouse_id')->constrained();     // stock is sold from here
            $t->string('address')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('counters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $t->string('code', 20);
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['outlet_id', 'code']);
        });

        Schema::create('pos_sessions', function (Blueprint $t) {
            $t->id();
            $t->string('session_number')->unique();
            $t->foreignId('counter_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->decimal('opening_cash', 14, 2)->default(0);
            $t->decimal('expected_cash', 14, 2)->nullable();   // opening + cash sales, set on close
            $t->decimal('closing_cash', 14, 2)->nullable();    // counted by the cashier
            $t->decimal('variance', 14, 2)->nullable();
            $t->string('status', 20)->default('open');         // open | closed
            $t->text('close_notes')->nullable();
            $t->timestamp('opened_at')->useCurrent();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
        });

        Schema::table('invoices', function (Blueprint $t) {
            $t->foreign('pos_session_id')->references('id')->on('pos_sessions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropForeign(['pos_session_id']));
        Schema::dropIfExists('pos_sessions');
        Schema::dropIfExists('counters');
        Schema::dropIfExists('outlets');
    }
};
