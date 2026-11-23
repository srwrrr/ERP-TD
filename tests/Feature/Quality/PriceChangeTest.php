<?php

namespace Tests\Feature\Quality;

use App\Models\Item;
use App\Models\ItemPriceChange;
use App\Models\QualityRule;
use Tests\Feature\Baseline\BaselineTestCase;

/** Sensitive changes (FR-Q7, FR-Q8; Sors weakness IP-3): reasons for price/status changes, approval for large ones. */
class PriceChangeTest extends BaselineTestCase
{
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Nimbus Portable SSD 1TB', 'sku' => 'SSD-1', 'type' => 'standard', 'status' => 'active', 'unit' => 'pcs',
            'selling_price' => 10000, 'regular_price' => 12000, 'purchasing_price' => 7000, 'reorder_level' => 1,
            ...$overrides,
        ];
    }

    private function create(): Item
    {
        $this->actingAs($this->userWithRole('manager'))->post('/modules/item/items', $this->payload())->assertSessionHasNoErrors();

        return Item::where('sku', 'SSD-1')->sole();
    }

    public function test_a_small_change_needs_a_reason_and_applies_at_once(): void
    {
        $item = $this->create();
        $editor = $this->userWithRole('manager');

        $this->actingAs($editor)->put("/modules/item/items/{$item->id}", $this->payload(['purchasing_price' => 7300]))
            ->assertSessionHasErrors('change_reason');
        $this->actingAs($editor)->put("/modules/item/items/{$item->id}", $this->payload(['selling_price' => 10500, 'change_reason' => 'Supplier cost up 4%']))
            ->assertSessionHasNoErrors();

        $this->assertEquals(10500, $item->fresh()->selling_price, '5% is under the 20% limit');
        $this->assertSame('Supplier cost up 4%', $item->history()->where('field', 'selling_price')->value('reason'));
        $this->assertSame(0, ItemPriceChange::count());
    }

    public function test_saving_without_touching_prices_needs_no_reason(): void
    {
        $item = $this->create();
        $this->actingAs($this->userWithRole('manager'))->put("/modules/item/items/{$item->id}", $this->payload(['reorder_level' => 5]))
            ->assertSessionHasNoErrors();
    }

    public function test_a_large_change_waits_for_someone_else(): void
    {
        $item = $this->create();
        $requester = $this->userWithRole('manager');

        $this->actingAs($requester)->put("/modules/item/items/{$item->id}", $this->payload(['selling_price' => 7000, 'change_reason' => 'Match competitor']))
            ->assertSessionHasNoErrors()->assertRedirect(route('item.items.show', $item));

        $this->assertEquals(10000, $item->fresh()->selling_price, 'a 30% cut does not apply on save');
        $change = ItemPriceChange::sole();
        $this->assertSame(['pending', '10000.00', '7000.00'], [$change->status, $change->old_price, $change->new_price]);

        $this->actingAs($requester)->post("/modules/item/items/{$item->id}/price-changes/{$change->id}/approve")
            ->assertSessionHas('error', 'You cannot approve your own request. Ask someone else.');
        $this->actingAs($this->userWithRole('staff'))->post("/modules/item/items/{$item->id}/price-changes/{$change->id}/approve")->assertForbidden();

        $approver = $this->userWithRole('manager');
        $this->actingAs($approver)->post("/modules/item/items/{$item->id}/price-changes/{$change->id}/approve")->assertSessionHas('success');

        $this->assertEquals(7000, $item->fresh()->selling_price);
        $entry = $item->history()->where('field', 'selling_price')->sole();
        $this->assertSame($approver->id, $entry->user_id);
        $this->assertStringContainsString('Match competitor (requested by', $entry->reason);
        $this->assertDatabaseHas('approval_requests', ['action' => 'item.price_change', 'status' => 'approved', 'requested_by' => $requester->id, 'decided_by' => $approver->id]);
    }

    public function test_a_rejected_change_keeps_the_old_price_and_a_newer_request_replaces_an_older_one(): void
    {
        $item = $this->create();
        $requester = $this->userWithRole('manager');
        $this->actingAs($requester)->put("/modules/item/items/{$item->id}", $this->payload(['selling_price' => 15000, 'change_reason' => 'Typo?']));
        $this->actingAs($requester)->put("/modules/item/items/{$item->id}", $this->payload(['selling_price' => 13000, 'change_reason' => 'New MSRP']));

        $this->assertSame(['cancelled', 'pending'], ItemPriceChange::orderBy('id')->pluck('status')->all());
        $change = ItemPriceChange::where('status', 'pending')->sole();

        $reviewer = $this->userWithRole('manager');
        $this->actingAs($reviewer)->post("/modules/item/items/{$item->id}/price-changes/{$change->id}/reject", ['comment' => ''])->assertSessionHasErrors('comment');
        $this->actingAs($reviewer)->post("/modules/item/items/{$item->id}/price-changes/{$change->id}/reject", ['comment' => 'Above MSRP'])->assertSessionHas('success');

        $this->assertEquals(10000, $item->fresh()->selling_price);
        $this->assertSame('rejected', $change->fresh()->status);
        $this->actingAs($reviewer)->get("/modules/item/items/{$item->id}")->assertInertia(fn ($p) => $p->where('price_change', null));
    }

    public function test_an_approved_price_that_breaks_a_rule_is_flagged(): void
    {
        QualityRule::create(['name' => 'Not above regular', 'field' => 'selling_price', 'type' => 'not_above_field',
            'params' => ['other' => 'regular_price'], 'severity' => 'error', 'category' => 'Pricing']);
        $item = $this->create();
        $this->actingAs($this->userWithRole('manager'))->put("/modules/item/items/{$item->id}", $this->payload(['selling_price' => 12500, 'change_reason' => 'Shortage']));
        $change = ItemPriceChange::sole();

        $this->actingAs($this->userWithRole('manager'))->post("/modules/item/items/{$item->id}/price-changes/{$change->id}/approve");
        $this->assertSame(1, $item->qualityIssues()->live()->count(), 'the checker runs after the approved price is applied');
    }

    public function test_the_sors_baseline_needs_neither_reason_nor_approval(): void
    {
        config(['quality.publish_gate' => false]);
        $item = $this->create();
        $this->actingAs($this->userWithRole('manager'))->put("/modules/item/items/{$item->id}", $this->payload(['selling_price' => 1, 'status' => 'inactive']))
            ->assertSessionHasNoErrors();

        $this->assertEquals(1, $item->fresh()->selling_price, 'a 99.99% cut, applied silently, as in Sors');
        $this->assertNull($item->history()->where('field', 'selling_price')->value('reason'));
    }
}
