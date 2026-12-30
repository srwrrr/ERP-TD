<?php

namespace Tests\Feature\Quality;

use App\Models\ApprovalRequest;
use App\Models\Item;
use App\Models\QualityRule;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Baseline\BaselineTestCase;

/** Review workflow, separation of duties and the publish gate (FR-Q6, FR-Q7; fixes IP-1, IQ-2/IP-4 going live). */
class ReviewWorkflowTest extends BaselineTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        QualityRule::create(['name' => 'Has description', 'field' => 'description', 'type' => 'required', 'severity' => 'error', 'category' => 'Content']);
        QualityRule::create(['name' => 'Price above zero', 'field' => 'selling_price', 'type' => 'numeric_range', 'params' => ['min' => 0.01], 'severity' => 'error', 'category' => 'Pricing']);
        QualityRule::create(['name' => 'Has weight', 'field' => 'weight_kg', 'type' => 'required', 'severity' => 'warning', 'category' => 'Logistics']);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Lumio Access Point E140', 'sku' => 'AP-1', 'type' => 'standard', 'status' => 'active', 'unit' => 'pcs',
            'selling_price' => 3700, 'purchasing_price' => 2500, 'reorder_level' => 1, 'available_in_ecommerce' => true,
            'description' => 'Wi-Fi 6 ceiling access point.',
            ...$overrides,
        ];
    }

    private function create(array $overrides = []): Item
    {
        $this->actingAs($this->userWithRole('manager'))->post('/modules/item/items', $this->payload($overrides))->assertSessionHasNoErrors();

        return Item::where('sku', $overrides['sku'] ?? 'AP-1')->sole();
    }

    private function base(Item $item): string
    {
        return "/modules/item/items/{$item->id}";
    }

    public function test_ticking_available_online_no_longer_publishes_by_itself(): void
    {
        $item = $this->create();

        $this->assertTrue($item->available_in_ecommerce, 'still marked for the website');
        $this->assertNull($item->published_at, 'but not live');
        $this->assertSame('draft', $item->review_status);
    }

    public function test_the_sors_baseline_mode_publishes_on_save(): void
    {
        config(['quality.publish_gate' => false]);
        $item = $this->create(['selling_price' => 0]);

        $this->assertNotNull($item->fresh()->published_at, 'as in Sors: saved with a ৳0 price and live immediately');
        $this->actingAs($this->userWithRole('manager'))->post("{$this->base($item)}/review/submit")->assertSessionHas('error');
    }

    public function test_submit_needs_a_clean_item_and_the_editor_cannot_approve_it(): void
    {
        $editor = $this->userWithRole('manager');
        $this->actingAs($editor)->post('/modules/item/items', $this->payload(['description' => null]));
        $item = Item::where('sku', 'AP-1')->sole();

        $this->actingAs($editor)->post("{$this->base($item)}/review/submit")->assertSessionHas('error');
        $this->assertSame('draft', $item->fresh()->review_status, 'blocked by the error-level issue');

        $this->actingAs($editor)->put($this->base($item), $this->payload(['description' => 'Now described.']))->assertSessionHasNoErrors();
        $this->actingAs($editor)->post("{$this->base($item)}/review/submit")->assertSessionHas('success');
        $this->assertSame('in_review', $item->fresh()->review_status);

        // The submitter cannot approve (shared approval engine, I-3) ...
        $this->actingAs($editor)->post("{$this->base($item)}/review/approve")->assertSessionHas('error');

        // ... and neither can a second person who edited the content but did not submit.
        $coEditor = $this->userWithRole('manager');
        $this->actingAs($coEditor)->post("{$this->base($item)}/images", ['images' => [UploadedFile::fake()->image('a.jpg')]]);
        $this->assertSame('draft', $item->fresh()->review_status, 'adding an image is a content change: back to draft');
        $this->actingAs($editor)->post("{$this->base($item)}/review/submit");
        $this->actingAs($coEditor)->post("{$this->base($item)}/review/approve")->assertSessionHas('error', 'You edited this item since its last approval, so someone else must approve it.');

        $reviewer = $this->userWithRole('manager');
        $this->actingAs($reviewer)->post("{$this->base($item)}/review/approve", ['comment' => 'Looks good'])->assertSessionHas('success');

        $item->refresh();
        $this->assertSame('approved', $item->review_status);
        $this->assertNotNull($item->published_at);
        $this->assertDatabaseHas('approval_requests', ['subject_id' => $item->id, 'action' => 'item.publish', 'status' => 'approved',
            'requested_by' => $editor->id, 'decided_by' => $reviewer->id, 'comment' => 'Looks good']);
    }

    public function test_editing_website_content_takes_an_approved_item_offline_but_a_stock_setting_does_not(): void
    {
        $item = $this->approvedLiveItem();
        $editor = $this->userWithRole('manager');

        $this->actingAs($editor)->put($this->base($item), $this->payload(['reorder_level' => 9]));
        $this->assertNotNull($item->fresh()->published_at, 'reorder level is not website content');

        $this->actingAs($editor)->put($this->base($item), $this->payload(['reorder_level' => 9, 'name' => 'Lumio Access Point E140 Pro']));
        $item->refresh();
        $this->assertSame('draft', $item->review_status);
        $this->assertNull($item->published_at);
        $this->assertTrue($item->history()->where(['field' => 'review_status', 'old_value' => 'approved', 'new_value' => 'draft'])->exists());
        $this->assertTrue($item->history()->where('field', 'published_at')->whereNull('new_value')->exists(), 'going offline is in the item history');
    }

    public function test_a_live_item_that_breaks_an_error_rule_comes_off_the_website(): void
    {
        $item = $this->approvedLiveItem();
        config(['quality.price_approval_percent' => null]); // test the gate alone, without the price-approval step

        // Price is not website content, so the item stays approved, but a ৳0 price is an error: the gate takes it down.
        $this->actingAs($this->userWithRole('manager'))->put($this->base($item), $this->payload(['selling_price' => 0, 'change_reason' => 'Clearance']));
        $item->refresh();
        $this->assertSame('approved', $item->review_status);
        $this->assertNull($item->published_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'item.unpublished', 'subject_id' => $item->id]);

        // Fixing it allows publishing again without a new review.
        $this->actingAs($this->userWithRole('manager'))->put($this->base($item), $this->payload(['selling_price' => 3600, 'change_reason' => 'Corrected price']));
        $this->actingAs($this->userWithRole('manager'))->post("{$this->base($item)}/publish")->assertSessionHas('success');
        $this->assertNotNull($item->fresh()->published_at);
    }

    public function test_request_changes_needs_a_note_and_the_item_can_be_resubmitted(): void
    {
        $editor = $this->userWithRole('manager');
        $this->actingAs($editor)->post('/modules/item/items', $this->payload());
        $item = Item::where('sku', 'AP-1')->sole();
        $this->actingAs($editor)->post("{$this->base($item)}/review/submit");
        $reviewer = $this->userWithRole('manager');

        $this->actingAs($reviewer)->post("{$this->base($item)}/review/request-changes", ['comment' => ''])->assertSessionHasErrors('comment');
        $this->actingAs($reviewer)->post("{$this->base($item)}/review/request-changes", ['comment' => 'Add the PoE details'])->assertSessionHas('success');
        $this->assertSame('needs_changes', $item->fresh()->review_status);

        $this->actingAs($editor)->get($this->base($item))
            ->assertInertia(fn ($p) => $p->where('review.status', 'needs_changes')->where('review.history.0.comment', 'Add the PoE details'));
        $this->actingAs($editor)->post("{$this->base($item)}/review/submit")->assertSessionHas('success');
        $this->assertSame(2, ApprovalRequest::where('subject_id', $item->id)->count());
    }

    public function test_staff_cannot_approve_and_warnings_do_not_block(): void
    {
        $item = $this->create(); // has a warning (no weight) but no errors
        $this->actingAs($this->userWithRole('manager'))->post("{$this->base($item)}/review/submit")->assertSessionHas('success');

        $this->actingAs($this->userWithRole('staff'))->post("{$this->base($item)}/review/approve")->assertForbidden();
        $this->actingAs($this->userWithRole('manager'))->post("{$this->base($item)}/review/approve")->assertSessionHas('success');
        $this->assertNotNull($item->fresh()->published_at);
    }

    private function approvedLiveItem(): Item
    {
        $item = $this->create();
        $this->actingAs($this->userWithRole('manager'))->post("{$this->base($item)}/review/submit");
        $this->actingAs($this->userWithRole('manager'))->post("{$this->base($item)}/review/approve")->assertSessionHas('success');
        $this->assertNotNull($item->fresh()->published_at);

        return $item->fresh();
    }

    public function test_a_website_moderator_publishes_their_own_item_without_a_second_approver(): void
    {
        $moderator = $this->userWithRole('website-moderator');
        $this->actingAs($moderator)->post('/modules/item/items', $this->payload())->assertSessionHasNoErrors();
        $item = Item::where('sku', 'AP-1')->sole();

        $this->actingAs($moderator)->post("{$this->base($item)}/review/publish-direct")->assertSessionHas('success', 'Published.');

        $item->refresh();
        $this->assertSame('approved', $item->review_status);
        $this->assertNotNull($item->published_at);
        $this->assertDatabaseHas('approval_requests', ['subject_id' => $item->id, 'action' => 'item.publish', 'status' => 'approved',
            'requested_by' => $moderator->id, 'decided_by' => $moderator->id]);
    }

    public function test_a_website_moderator_still_cannot_publish_an_item_with_errors(): void
    {
        $moderator = $this->userWithRole('website-moderator');
        $this->actingAs($moderator)->post('/modules/item/items', $this->payload(['selling_price' => 0]));
        $item = Item::where('sku', 'AP-1')->sole();

        $this->actingAs($moderator)->post("{$this->base($item)}/review/publish-direct")
            ->assertSessionHas('error', 'Fix the 1 error-level quality issue(s) before publishing.');
        $this->assertNull($item->fresh()->published_at);
    }

    public function test_managers_and_full_access_admins_do_not_get_direct_publishing(): void
    {
        $item = $this->create();
        $fullAccess = User::factory()->create(['has_full_access' => true, 'status' => 'active',
            'role_id' => Role::where('slug', 'admin')->value('id')]);

        $this->assertFalse($this->userWithRole('manager')->canPublishDirectly());
        $this->assertFalse($fullAccess->canPublishDirectly());
        $this->actingAs($fullAccess)->post("{$this->base($item)}/review/publish-direct")
            ->assertSessionHas('error', 'Only a website moderator can publish without review.');
        $this->assertNull($item->fresh()->published_at);
    }
}
