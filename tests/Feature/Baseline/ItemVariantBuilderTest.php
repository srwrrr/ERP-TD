<?php

namespace Tests\Feature\Baseline;

use App\Models\AttributeSet;
use App\Models\Item;

/** Variants built from attribute sets, saved through the item form (FR-B3). */
class ItemVariantBuilderTest extends BaselineTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $color = AttributeSet::create(['name' => 'Color', 'code' => 'color', 'is_required' => true, 'is_active' => true]);
        $switch = AttributeSet::create(['name' => 'Switch Type', 'code' => 'switch', 'is_required' => false, 'is_active' => true]);
        foreach (['Black', 'White'] as $n => $value) {
            $color->values()->create(['value' => $value, 'position' => $n]);
        }
        foreach (['Red', 'Brown'] as $n => $value) {
            $switch->values()->create(['value' => $value, 'position' => $n]);
        }
    }

    private function payload(array $variants): array
    {
        return [
            'name' => 'Test Keyboard', 'sku' => 'KB-1', 'type' => 'standard', 'status' => 'active', 'unit' => 'pcs',
            'selling_price' => 5000, 'purchasing_price' => 3500, 'reorder_level' => 0, 'variants' => $variants,
        ];
    }

    private function variant(string $sku, array $pairs, bool $default = false): array
    {
        return [
            'name' => implode(' / ', $pairs), 'sku' => $sku, 'is_default' => $default,
            'combination' => array_map(fn ($set, $value) => compact('set', 'value'), array_keys($pairs), $pairs),
        ];
    }

    public function test_variants_with_combinations_are_saved_with_one_default(): void
    {
        $admin = $this->userWithRole('admin', ['HO']);

        $this->actingAs($admin)->post('/modules/item/items', $this->payload([
            $this->variant('KB-1-BLACK-RED', ['color' => 'Black', 'switch' => 'Red']),
            $this->variant('KB-1-WHITE-RED', ['color' => 'White', 'switch' => 'Red'], true),
        ]))->assertSessionHasNoErrors();

        $variants = Item::where('sku', 'KB-1')->firstOrFail()->variants()->orderBy('id')->get();
        $this->assertSame([['set' => 'color', 'value' => 'Black'], ['set' => 'switch', 'value' => 'Red']], $variants[0]->combination);
        $this->assertSame([false, true], $variants->pluck('is_default')->all());
    }

    public function test_first_variant_becomes_default_when_none_is_ticked(): void
    {
        $admin = $this->userWithRole('admin', ['HO']);

        $this->actingAs($admin)->post('/modules/item/items', $this->payload([
            ['name' => 'Black', 'sku' => 'KB-1-B'],
            ['name' => 'White', 'sku' => 'KB-1-W'],
        ]))->assertSessionHasNoErrors();

        $variants = Item::where('sku', 'KB-1')->firstOrFail()->variants()->orderBy('id')->get();
        $this->assertSame([true, false], $variants->pluck('is_default')->all());
        $this->assertNull($variants[0]->combination, 'variants typed by hand have no combination');
    }

    public function test_bad_combinations_are_rejected(): void
    {
        $admin = $this->userWithRole('admin', ['HO']);

        $this->actingAs($admin)->post('/modules/item/items', $this->payload([
            $this->variant('KB-1-A', ['color' => 'Pink']),
            $this->variant('KB-1-B', ['switch' => 'Red']),
            $this->variant('KB-1-C', ['color' => 'Black']),
            $this->variant('KB-1-D', ['color' => 'Black']),
        ]))->assertSessionHasErrors(['variants.0.combination', 'variants.1.combination', 'variants.3.combination']);

        $this->assertNull(Item::where('sku', 'KB-1')->first(), 'nothing is saved');
    }

    public function test_editing_keeps_existing_variant_rows(): void
    {
        $admin = $this->userWithRole('admin', ['HO']);
        $this->actingAs($admin)->post('/modules/item/items', $this->payload([
            $this->variant('KB-1-BLACK', ['color' => 'Black']),
        ]));
        $item = Item::where('sku', 'KB-1')->firstOrFail();
        $black = $item->variants()->firstOrFail();

        // Generate again with White added: the Black row comes back with its id, White is new.
        $this->actingAs($admin)->put("/modules/item/items/{$item->id}", $this->payload([
            ['id' => $black->id, ...$this->variant('KB-1-BLACK', ['color' => 'Black'], true)],
            $this->variant('KB-1-WHITE', ['color' => 'White']),
        ]))->assertSessionHasNoErrors();

        $this->assertSame(2, $item->variants()->count());
        $this->assertTrue($black->fresh()->is_default);
    }

    public function test_form_receives_active_attribute_sets(): void
    {
        AttributeSet::create(['name' => 'Old', 'code' => 'old', 'is_required' => false, 'is_active' => false]);

        $this->actingAs($this->userWithRole('admin', ['HO']))->get('/modules/item/items/create')
            ->assertInertia(fn ($page) => $page
                ->has('attributeSets', 2)
                ->where('attributeSets.0.code', 'color')
                ->where('attributeSets.0.values', ['Black', 'White']));
    }
}
