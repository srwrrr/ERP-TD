<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Item module reference data, modelled on Sors: Units, Attribute Sets (with values) and Specification Templates
 * (with ordered rows). items.unit keeps holding the unit code, so nothing that reads it changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('name', 40);
            $t->string('code', 20)->unique();
            $t->string('plural_name', 40)->nullable();
            $t->foreignId('base_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $t->decimal('multiplier', 14, 4)->default(1);   // how many base units one of this unit is
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('attribute_sets', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->string('code', 60)->unique();
            $t->boolean('is_required')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('attribute_values', function (Blueprint $t) {
            $t->id();
            $t->foreignId('attribute_set_id')->constrained()->cascadeOnDelete();
            $t->string('value', 80);
            $t->unsignedSmallInteger('position')->default(0);
            $t->unique(['attribute_set_id', 'value']);
        });

        Schema::create('specification_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
            $t->string('description', 255)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('specification_template_rows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('specification_template_id')->constrained()->cascadeOnDelete();
            $t->string('group', 60)->nullable();   // e.g. "Display", "Connectivity"
            $t->string('label', 80);
            $t->unsignedSmallInteger('position')->default(0);
        });

        // Units are reference data every item needs, so they ship with the schema. Same list as Sors, including
        // its overlap (Pcs / Piece / Unit all mean one item), which the baseline keeps on purpose.
        $now = now();
        foreach ([
            ['Pcs', 'pcs', 'pieces'], ['Piece', 'pc', 'pieces'], ['Unit', 'unit', 'units'],
            ['Kilogram', 'kg', 'kilograms'], ['Liter', 'l', 'liters'], ['Meter', 'm', 'meters'],
        ] as [$name, $code, $plural]) {
            DB::table('units')->insert(['name' => $name, 'code' => $code, 'plural_name' => $plural, 'created_at' => $now, 'updated_at' => $now]);
        }
        $base = DB::table('units')->pluck('id', 'code');
        foreach ([['Gram', 'g', 'grams', 'kg', 0.001], ['Milliliter', 'ml', 'milliliters', 'l', 0.001], ['Centimeter', 'cm', 'centimeters', 'm', 0.01]] as [$name, $code, $plural, $of, $mult]) {
            DB::table('units')->insert([
                'name' => $name, 'code' => $code, 'plural_name' => $plural, 'base_unit_id' => $base[$of], 'multiplier' => $mult,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('specification_template_rows');
        Schema::dropIfExists('specification_templates');
        Schema::dropIfExists('attribute_values');
        Schema::dropIfExists('attribute_sets');
        Schema::dropIfExists('units');
    }
};
