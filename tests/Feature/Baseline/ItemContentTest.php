<?php

namespace Tests\Feature\Baseline;

use App\Models\Item;
use App\Models\ItemChange;
use App\Models\SpecificationTemplate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** The full Sors item record: storefront content, physical data, specifications, images and change history. */
class ItemContentTest extends BaselineTestCase
{
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Pulsar 75% Keyboard', 'sku' => 'KB-75', 'type' => 'standard', 'status' => 'active', 'unit' => 'pcs',
            'selling_price' => 6500, 'regular_price' => 7000, 'purchasing_price' => 4800, 'reorder_level' => 2, 'vat_rate' => 5,
            'warranty_days' => 365, 'weight_kg' => 0.85, 'length_cm' => 33, 'width_cm' => 14, 'height_cm' => 4,
            'short_description' => 'Compact 75% board with hot-swap switches.',
            'description' => "Aluminium case.\nTri-mode connection.",
            'key_features' => ['Hot-swap', '', '  Tri-mode  '],
            'meta_title' => 'Pulsar 75% Keyboard', 'meta_description' => 'Compact keyboard',
            'specifications' => [['group' => 'Switches', 'label' => 'Switch type', 'value' => 'Brown'], ['label' => 'Layout', 'value' => '75%']],
            ...$overrides,
        ];
    }

    public function test_an_item_stores_its_content_specifications_and_a_creation_entry(): void
    {
        $admin = $this->userWithRole('admin');
        $template = SpecificationTemplate::create(['name' => 'Keyboard']);

        $this->actingAs($admin)->post('/modules/item/items', $this->payload(['specification_template_id' => $template->id]))
            ->assertSessionHasNoErrors();

        $item = Item::where('sku', 'KB-75')->firstOrFail();
        $this->assertSame(['Hot-swap', 'Tri-mode'], $item->key_features, 'blank bullets are dropped and trimmed');
        $this->assertEquals(0.85, $item->weight_kg);
        $this->assertSame(365, $item->warranty_days);
        $this->assertSame($template->id, $item->specification_template_id);
        $this->assertSame(['Switch type', 'Layout'], $item->specifications->pluck('label')->all());
        $this->assertNull($item->specifications[1]->group);
        $this->assertDatabaseHas('item_changes', ['item_id' => $item->id, 'field' => 'created', 'user_id' => $admin->id]);
    }

    public function test_each_changed_field_is_recorded_with_old_and_new_value(): void
    {
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)->post('/modules/item/items', $this->payload());
        $item = Item::where('sku', 'KB-75')->firstOrFail();

        // Item Quality mode asks for a reason on price/status changes (FR-Q8); the baseline would not.
        $this->actingAs($admin)->put("/modules/item/items/{$item->id}", $this->payload(['selling_price' => 6900, 'status' => 'inactive']))
            ->assertSessionHasErrors('change_reason');
        $this->actingAs($admin)->put("/modules/item/items/{$item->id}", $this->payload(['selling_price' => 6900, 'status' => 'inactive', 'change_reason' => 'New supplier price']))
            ->assertSessionHasNoErrors();

        $changes = ItemChange::where('item_id', $item->id)->where('field', '!=', 'created')->get()->keyBy('field');
        $this->assertEqualsCanonicalizing(['selling_price', 'status'], $changes->keys()->all(), 'unchanged fields are not logged');
        $this->assertSame('6500.00', $changes['selling_price']->old_value);
        $this->assertSame('6900.00', $changes['selling_price']->new_value);
        $this->assertSame($admin->id, $changes['status']->user_id);
        $this->assertSame('New supplier price', $changes['selling_price']->reason);
    }

    public function test_baseline_accepts_a_zero_price_and_a_sale_price_above_regular_on_a_published_item(): void
    {
        // Pins Sors weaknesses IQ-2 and IQ-3. Item Quality will flag and block these; the baseline must not.
        $this->actingAs($this->userWithRole('admin'))->post('/modules/item/items', $this->payload([
            'sku' => 'ZERO-1', 'selling_price' => 0, 'regular_price' => null, 'available_in_ecommerce' => true,
            'short_description' => null, 'description' => null, 'key_features' => [], 'specifications' => [],
        ]))->assertSessionHasNoErrors();
        $this->actingAs($this->userWithRole('admin'))->post('/modules/item/items', $this->payload(['sku' => 'HIGH-1', 'selling_price' => 16500, 'regular_price' => 16000]))
            ->assertSessionHasNoErrors();

        $zero = Item::where('sku', 'ZERO-1')->firstOrFail();
        $this->assertTrue($zero->available_in_ecommerce);
        $this->assertEquals(0, $zero->selling_price);
        $this->assertNull($zero->key_features);
        $this->assertTrue(Item::where('sku', 'HIGH-1')->value('selling_price') > Item::where('sku', 'HIGH-1')->value('regular_price'));
    }

    public function test_images_can_be_added_described_and_removed(): void
    {
        Storage::fake('public');
        $admin = $this->userWithRole('admin');
        $item = $this->item('IMG-1');

        $this->actingAs($admin)->post("/modules/item/items/{$item->id}/images", [
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')],
        ])->assertSessionHasNoErrors();

        $images = $item->images()->get();
        $this->assertCount(2, $images);
        Storage::disk('public')->assertExists($images[0]->path);

        $this->actingAs($admin)->put("/modules/item/items/{$item->id}/images/{$images[0]->id}", ['alt_text' => 'Front view'])->assertSessionHasNoErrors();
        $this->assertSame('Front view', $images[0]->fresh()->alt_text);

        $this->actingAs($admin)->delete("/modules/item/items/{$item->id}/images/{$images[1]->id}");
        Storage::disk('public')->assertMissing($images[1]->path);
        $this->assertCount(1, $item->images()->get());
    }

    public function test_only_images_are_accepted_and_an_image_belongs_to_its_item(): void
    {
        Storage::fake('public');
        $admin = $this->userWithRole('admin');
        $item = $this->item('IMG-2');
        $other = $this->item('IMG-3');

        $this->actingAs($admin)->post("/modules/item/items/{$item->id}/images", ['images' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])
            ->assertSessionHasErrors('images.0');

        $this->actingAs($admin)->post("/modules/item/items/{$other->id}/images", ['images' => [UploadedFile::fake()->image('c.jpg')]]);
        $foreign = $other->images()->firstOrFail();
        $this->actingAs($admin)->delete("/modules/item/items/{$item->id}/images/{$foreign->id}")->assertNotFound();
    }

    public function test_the_item_page_shows_content_and_history_and_staff_cannot_upload(): void
    {
        Storage::fake('public');
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)->post('/modules/item/items', $this->payload());
        $item = Item::where('sku', 'KB-75')->firstOrFail();

        $staff = $this->userWithRole('staff');
        $this->actingAs($staff)->get("/modules/item/items/{$item->id}")
            ->assertInertia(fn ($p) => $p->component('item/items/Show')
                ->where('item.key_features', ['Hot-swap', 'Tri-mode'])
                ->has('item.specifications', 2)
                ->has('history', 1));

        $this->actingAs($staff)->post("/modules/item/items/{$item->id}/images", ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertForbidden();
    }

    public function test_the_form_offers_specification_templates_with_their_rows(): void
    {
        SpecificationTemplate::create(['name' => 'Mouse'])->rows()->create(['label' => 'Max DPI', 'position' => 0]);

        $this->actingAs($this->userWithRole('admin'))->get('/modules/item/items/create')
            ->assertInertia(fn ($p) => $p->where('templates.0.name', 'Mouse')->where('templates.0.rows.0.label', 'Max DPI'));
    }
}
