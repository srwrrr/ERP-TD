<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Review workflow and publish gate (FR-Q6, FR-Q7).
 *
 * available_in_ecommerce keeps its Sors meaning: the item is *meant* for the website.
 * published_at is new: the item is *actually* live. Only the review workflow sets it while the gate is on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('review_status', 20)->default('draft')->index(); // draft | in_review | needs_changes | approved
            $table->timestamp('published_at')->nullable()->index();
        });

        // Under Sors rules every item marked for the website was live, reviewed or not.
        // The "item.publish" approval policy is seeded by AclSeeder.
        DB::table('items')->where('available_in_ecommerce', true)->update(['published_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('items', fn (Blueprint $table) => $table->dropColumn(['review_status', 'published_at']));
    }
};
