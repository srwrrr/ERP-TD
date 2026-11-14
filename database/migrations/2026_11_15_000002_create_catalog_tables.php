<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** BASELINE (v0) catalog: brands, categories, items with variants, mirroring the existing ERP's Item module. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('slug')->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $t->string('name');
            $t->string('slug')->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('items', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('sku')->unique();
            $t->string('slug')->unique();
            $t->string('barcode')->nullable()->unique();
            $t->string('type', 20)->default('standard');     // standard | service | package
            $t->string('status', 20)->default('active');     // draft | active | inactive
            $t->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->string('unit', 20)->default('pcs');
            $t->boolean('has_variants')->default(false);
            $t->decimal('selling_price', 14, 2)->default(0);
            $t->decimal('purchasing_price', 14, 2)->default(0);
            $t->boolean('available_in_pos')->default(true);
            $t->boolean('available_in_ecommerce')->default(false);
            $t->boolean('is_saleable')->default(true);
            $t->boolean('is_purchaseable')->default(true);
            $t->boolean('is_returnable')->default(true);
            $t->boolean('is_serialized')->default(false);
            $t->boolean('is_track_inventory')->default(true);
            $t->boolean('featured')->default(false);
            $t->unsignedInteger('reorder_level')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['status', 'brand_id']);
        });

        Schema::create('category_item', function (Blueprint $t) {
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->primary(['category_id', 'item_id']);
        });

        Schema::create('item_variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained()->cascadeOnDelete();
            $t->string('name');                               // e.g. "Black / Red switch"
            $t->string('sku')->unique();
            $t->string('barcode')->nullable()->unique();
            $t->decimal('selling_price', 14, 2)->nullable();
            $t->decimal('purchasing_price', 14, 2)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_variants');
        Schema::dropIfExists('category_item');
        Schema::dropIfExists('items');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('brands');
    }
};
