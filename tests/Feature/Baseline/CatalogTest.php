<?php

namespace Tests\Feature\Baseline;

use App\Models\Brand;
use App\Models\Item;

class CatalogTest extends BaselineTestCase
{
    public function test_item_with_variants_and_categories_can_be_created_and_updated(): void
    {
        $admin = $this->userWithRole('admin', ['HO']);
        $brand = Brand::create(['name' => 'Acme', 'slug' => 'acme']);

        $this->actingAs($admin)->post('/modules/item/items', [
            'name' => 'Test Keyboard', 'sku' => 'KB-1', 'type' => 'standard', 'status' => 'active', 'unit' => 'pcs',
            'brand_id' => $brand->id, 'selling_price' => 5000, 'purchasing_price' => 3500, 'reorder_level' => 2,
            'variants' => [
                ['name' => 'Black', 'sku' => 'KB-1-B', 'barcode' => '111'],
                ['name' => 'White', 'sku' => 'KB-1-W', 'barcode' => '222'],
            ],
        ])->assertRedirect(route('item.items.index'));

        $item = Item::where('sku', 'KB-1')->firstOrFail();
        $this->assertTrue($item->has_variants);
        $this->assertCount(2, $item->variants);

        $this->actingAs($admin)->put("/modules/item/items/{$item->id}", [
            'name' => 'Test Keyboard', 'sku' => 'KB-1', 'type' => 'standard', 'status' => 'active', 'unit' => 'pcs',
            'selling_price' => 5200, 'purchasing_price' => 3500, 'reorder_level' => 2, 'change_reason' => 'Price review',
            'variants' => [['id' => $item->variants[0]->id, 'name' => 'Black', 'sku' => 'KB-1-B']],
        ])->assertRedirect(route('item.items.index'));

        $this->assertCount(1, $item->fresh()->variants, 'variants removed from the form are deleted');
    }

    public function test_sku_and_barcode_must_be_unique(): void
    {
        $admin = $this->userWithRole('admin');
        $this->item('DUP-1', ['barcode' => '999']);

        $this->actingAs($admin)->post('/modules/item/items', [
            'name' => 'Other', 'sku' => 'DUP-1', 'barcode' => '999', 'type' => 'standard', 'status' => 'active', 'unit' => 'pcs',
            'selling_price' => 1, 'purchasing_price' => 1, 'reorder_level' => 0,
        ])->assertSessionHasErrors(['sku', 'barcode']);
    }

    public function test_an_item_with_stock_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole('admin', ['HO']);
        $item = $this->item();
        $this->stock($this->warehouseIn('HO', 'HOW'), $item, 3);

        $this->actingAs($admin)->delete("/modules/item/items/{$item->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted($item);
    }

    public function test_a_brand_with_items_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole('admin');
        $brand = Brand::create(['name' => 'Acme', 'slug' => 'acme']);
        $this->item('B-1', ['brand_id' => $brand->id]);

        $this->actingAs($admin)->delete("/modules/item/brand/{$brand->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('brands', ['id' => $brand->id]);
    }

    public function test_item_list_filters_by_search_and_brand(): void
    {
        $admin = $this->userWithRole('admin');
        $a = Brand::create(['name' => 'Alpha', 'slug' => 'alpha']);
        $b = Brand::create(['name' => 'Beta', 'slug' => 'beta']);
        $this->item('A-1', ['name' => 'Alpha board', 'brand_id' => $a->id]);
        $this->item('B-1', ['name' => 'Beta board', 'brand_id' => $b->id]);

        $this->actingAs($admin)->get('/modules/item/items?search=alpha')
            ->assertInertia(fn ($p) => $p->has('items.data', 1)->where('items.data.0.sku', 'A-1'));
        $this->actingAs($admin)->get("/modules/item/items?brand_id={$b->id}")
            ->assertInertia(fn ($p) => $p->has('items.data', 1)->where('items.data.0.sku', 'B-1'));
    }
}
