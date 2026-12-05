<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Variants built from attribute sets (FR-B3, as in Sors).
 *
 * combination: which value of each set this variant is, e.g. [{"set":"color","value":"Black"},{"set":"switch_type","value":"Red (linear)"}].
 *             Null for variants typed in by hand.
 * is_default: the variant shown first (at most one per item).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_variants', function (Blueprint $t) {
            $t->jsonb('combination')->nullable()->after('name');
            $t->boolean('is_default')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('item_variants', function (Blueprint $t) {
            $t->dropColumn(['combination', 'is_default']);
        });
    }
};
