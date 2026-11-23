<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sensitive changes (FR-Q7, FR-Q8; fixes IP-3 "price changes ungated").
 *  - item_changes.reason: why a price or status was changed, kept next to the change itself
 *  - item_price_changes: a large selling-price change waits here until someone else approves it
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_changes', function (Blueprint $table) {
            $table->string('reason', 255)->nullable();
        });

        Schema::create('item_price_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('approval_request_id')->constrained()->cascadeOnDelete();
            $table->decimal('old_price', 14, 2);
            $table->decimal('new_price', 14, 2);
            $table->string('reason', 255);
            $table->string('status', 12)->default('pending')->index(); // pending | approved | rejected | cancelled
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_price_changes');
        Schema::table('item_changes', fn (Blueprint $table) => $table->dropColumn('reason'));
    }
};
