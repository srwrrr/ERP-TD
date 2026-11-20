<?php

namespace Tests\Feature\Baseline;

use App\Models\AttributeSet;
use App\Models\SpecificationTemplate;
use App\Models\Unit;

/** Item module reference screens modelled on Sors: Units, Attribute Sets, Specification Templates. */
class ItemReferenceDataTest extends BaselineTestCase
{
    public function test_units_ship_with_the_schema_including_the_sors_overlap(): void
    {
        $this->assertEqualsCanonicalizing(['pcs', 'pc', 'unit', 'kg', 'g', 'l', 'ml', 'm', 'cm'], Unit::pluck('code')->all());
        $this->assertSame('kg', Unit::where('code', 'g')->first()->baseUnit->code);
    }

    public function test_a_unit_can_be_created_and_used_by_an_item(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->post('/modules/item/units', ['name' => 'Box', 'code' => 'box', 'plural_name' => 'boxes', 'multiplier' => 1, 'is_active' => true])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['event' => 'unit.created']);

        $this->actingAs($admin)->post('/modules/item/items', [
            'name' => 'Cable box', 'sku' => 'CB-1', 'type' => 'standard', 'status' => 'active', 'unit' => 'box',
            'selling_price' => 100, 'purchasing_price' => 50, 'reorder_level' => 0,
        ])->assertSessionHasNoErrors();
    }

    public function test_an_item_cannot_use_a_unit_that_does_not_exist(): void
    {
        $this->actingAs($this->userWithRole('admin'))->post('/modules/item/items', [
            'name' => 'X', 'sku' => 'X-1', 'type' => 'standard', 'status' => 'active', 'unit' => 'bags',
            'selling_price' => 1, 'purchasing_price' => 1, 'reorder_level' => 0,
        ])->assertSessionHasErrors('unit');
    }

    public function test_a_unit_in_use_cannot_be_deleted_or_change_its_code(): void
    {
        $admin = $this->userWithRole('admin');
        $this->item('U-1'); // uses "pcs"
        $pcs = Unit::where('code', 'pcs')->firstOrFail();

        $this->actingAs($admin)->delete("/modules/item/units/{$pcs->id}")->assertSessionHas('error');
        $this->actingAs($admin)->put("/modules/item/units/{$pcs->id}", ['name' => 'Pcs', 'code' => 'pieces', 'multiplier' => 1])->assertSessionHas('error');
        $this->assertSame('pcs', $pcs->fresh()->code);
    }

    public function test_a_unit_cannot_be_its_own_base(): void
    {
        $kg = Unit::where('code', 'kg')->firstOrFail();

        $this->actingAs($this->userWithRole('admin'))->put("/modules/item/units/{$kg->id}", ['name' => 'Kilogram', 'code' => 'kg', 'base_unit_id' => $kg->id, 'multiplier' => 1])
            ->assertSessionHasErrors('base_unit_id');
    }

    public function test_an_attribute_set_keeps_its_values_in_order_and_ignores_blank_lines(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->post('/modules/item/attribute-sets', ['name' => 'Switch', 'code' => 'switch', 'values' => ['Red', '', 'Brown', ' Blue ']])
            ->assertSessionHasNoErrors();

        $set = AttributeSet::where('code', 'switch')->firstOrFail();
        $this->assertSame(['Red', 'Brown', 'Blue'], $set->values->pluck('value')->all());

        $this->actingAs($admin)->put("/modules/item/attribute-sets/{$set->id}", ['name' => 'Switch', 'code' => 'switch', 'values' => ['Blue']])->assertSessionHasNoErrors();
        $this->assertSame(['Blue'], $set->fresh()->values->pluck('value')->all());
    }

    public function test_an_attribute_set_needs_values_and_rejects_duplicates(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->post('/modules/item/attribute-sets', ['name' => 'Empty', 'code' => 'empty', 'values' => ['', ' ']])->assertSessionHasErrors('values');
        $this->actingAs($admin)->post('/modules/item/attribute-sets', ['name' => 'Dup', 'code' => 'dup', 'values' => ['Black', 'black']])->assertSessionHasErrors('values.1');
        $this->assertSame(0, AttributeSet::count());
    }

    public function test_a_specification_template_stores_grouped_rows_in_order(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->post('/modules/item/specification-templates', [
            'name' => 'Monitor', 'description' => 'Displays',
            'rows' => [['group' => 'Display', 'label' => 'Panel'], ['group' => '', 'label' => ''], ['group' => 'Display', 'label' => 'Refresh rate'], ['label' => 'Warranty']],
        ])->assertSessionHasNoErrors();

        $rows = SpecificationTemplate::where('name', 'Monitor')->firstOrFail()->rows;
        $this->assertSame(['Panel', 'Refresh rate', 'Warranty'], $rows->pluck('label')->all());
        $this->assertNull($rows[2]->group);
        $this->assertDatabaseHas('audit_logs', ['event' => 'spec_template.created']);
    }

    public function test_a_specification_template_needs_at_least_one_row(): void
    {
        $this->actingAs($this->userWithRole('admin'))->post('/modules/item/specification-templates', ['name' => 'Blank', 'rows' => [['label' => '']]])
            ->assertSessionHasErrors('rows');
    }

    public function test_staff_can_view_but_not_change_reference_data(): void
    {
        $staff = $this->userWithRole('staff');

        foreach (['units', 'attribute-sets', 'specification-templates'] as $screen) {
            $this->actingAs($staff)->get("/modules/item/{$screen}")->assertOk();
        }
        $this->actingAs($staff)->post('/modules/item/units', ['name' => 'Box', 'code' => 'box', 'multiplier' => 1])->assertForbidden();
        $this->actingAs($staff)->post('/modules/item/specification-templates', ['name' => 'T', 'rows' => [['label' => 'A']]])->assertForbidden();
    }
}
