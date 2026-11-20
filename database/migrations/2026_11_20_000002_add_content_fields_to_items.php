<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rest of the Sors item record: storefront content, physical data, pricing extras, specification values,
 * images and a field-level change history. Baseline on purpose: nothing here checks that the content is complete
 * before an item goes on sale (that is the Item Quality improvement).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $t) {
            $t->decimal('regular_price', 14, 2)->nullable()->after('selling_price');   // "MSRP" in Sors
            $t->decimal('vat_rate', 5, 2)->default(0)->after('regular_price');
            $t->unsignedInteger('warranty_days')->default(0);
            $t->decimal('weight_kg', 8, 3)->nullable();
            $t->decimal('length_cm', 8, 2)->nullable();
            $t->decimal('width_cm', 8, 2)->nullable();
            $t->decimal('height_cm', 8, 2)->nullable();
            $t->string('short_description', 500)->nullable();
            $t->text('description')->nullable();
            $t->jsonb('key_features')->nullable();          // list of bullet strings
            $t->string('meta_title', 120)->nullable();
            $t->string('meta_description', 300)->nullable();
            $t->foreignId('specification_template_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('item_specifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->string('group', 60)->nullable();
            $t->string('label', 80);
            $t->string('value', 255)->nullable();
            $t->unsignedSmallInteger('position')->default(0);
        });

        Schema::create('item_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->string('path');
            $t->string('alt_text', 160)->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });

        // Who changed which field, from what, to what. Sors shows the same on its item History tab.
        Schema::create('item_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('field', 60);                       // "created" for the creation row
            $t->text('old_value')->nullable();
            $t->text('new_value')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['item_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_changes');
        Schema::dropIfExists('item_images');
        Schema::dropIfExists('item_specifications');
        Schema::table('items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('specification_template_id');
            $t->dropColumn(['regular_price', 'vat_rate', 'warranty_days', 'weight_kg', 'length_cm', 'width_cm', 'height_cm',
                'short_description', 'description', 'key_features', 'meta_title', 'meta_description']);
        });
    }
};
