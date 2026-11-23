<?php

namespace Tests\Feature\Quality;

use App\Models\Item;
use App\Models\QualityIssue;
use App\Models\QualityRule;
use App\Quality\QualityChecker;
use Database\Seeders\QualityRuleSeeder;
use Tests\Feature\Baseline\BaselineTestCase;

/** Item Quality: stored score, issues opened and closed by checks, and the issue lifecycle (FR-Q1–Q4). */
class ItemQualityTest extends BaselineTestCase
{
    private function rule(string $name, string $field, string $type, ?array $params = null, string $severity = 'error'): QualityRule
    {
        return QualityRule::create(compact('name', 'field', 'type', 'params', 'severity') + ['category' => 'Content']);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Pulsar 75% Keyboard', 'sku' => 'KB-75', 'type' => 'standard', 'status' => 'active', 'unit' => 'pcs',
            'selling_price' => 6500, 'regular_price' => 7000, 'purchasing_price' => 4800, 'reorder_level' => 2,
            ...$overrides,
        ];
    }

    public function test_saving_an_item_stores_its_score_and_opens_an_issue_per_failed_rule(): void
    {
        $this->rule('Price above zero', 'selling_price', 'numeric_range', ['min' => 0.01]);
        $this->rule('Not above regular', 'selling_price', 'not_above_field', ['other' => 'regular_price']);
        $this->rule('Has description', 'description', 'required', null, 'warning');
        $this->rule('Has weight', 'weight_kg', 'required', null, 'warning');

        $this->actingAs($this->userWithRole('admin'))
            ->post('/modules/item/items', $this->payload(['selling_price' => 7500, 'weight_kg' => 1]))->assertSessionHasNoErrors();

        $item = Item::where('sku', 'KB-75')->firstOrFail();
        $this->assertEquals(50, $item->quality_score, '2 of 4 checks pass');
        $this->assertNotNull($item->quality_checked_at);
        $this->assertEqualsCanonicalizing(['Not above regular', 'Has description'],
            $item->qualityIssues()->with('rule')->get()->pluck('rule.name')->all());
        $this->assertSame('Selling price (7,500) is above Regular price (7,000)',
            $item->qualityIssues()->where('severity', 'error')->value('message'));
        $this->assertSame(0, $item->history()->whereIn('field', ['quality_score'])->count(), 'the score is not item history');
    }

    public function test_fixing_the_item_closes_the_issue_and_keeps_its_history(): void
    {
        $this->rule('Not above regular', 'selling_price', 'not_above_field', ['other' => 'regular_price']);
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)->post('/modules/item/items', $this->payload(['selling_price' => 7500]));
        $item = Item::where('sku', 'KB-75')->firstOrFail();
        $issue = $item->qualityIssues()->sole();

        $this->actingAs($admin)->put("/modules/item/items/{$item->id}", $this->payload(['selling_price' => 6900, 'change_reason' => 'Fix price']))->assertSessionHasNoErrors();

        $this->assertSame('closed', $issue->fresh()->status);
        $this->assertEquals(100, $item->fresh()->quality_score);
        $this->assertSame(['open', 'closed'], $issue->events()->reorder('id')->pluck('to_status')->all());

        // Breaking it again opens a new issue; the closed one stays as history.
        $this->actingAs($admin)->put("/modules/item/items/{$item->id}", $this->payload(['selling_price' => 7100, 'change_reason' => 'Promo']));
        $this->assertSame(2, $item->qualityIssues()->count());
        $this->assertSame(1, $item->qualityIssues()->live()->count());
    }

    public function test_issue_lifecycle_follows_the_cqars_transitions(): void
    {
        $this->rule('Has description', 'description', 'required');
        $item = $this->item('LC-1');
        app(QualityChecker::class)->check($item);
        $issue = $item->qualityIssues()->sole();
        $manager = $this->userWithRole('manager');
        $base = "/modules/item/quality-issues/{$issue->id}";

        $this->actingAs($manager)->post("{$base}/resolve")->assertSessionHas('error'); // open -> resolved is not allowed
        $this->actingAs($manager)->post("{$base}/dismiss", ['reason' => ''])->assertSessionHasErrors('reason');

        $this->actingAs($manager)->post("{$base}/assign", ['assigned_to' => $manager->id])->assertSessionHas('success');
        $this->assertSame(['in_progress', $manager->id], [$issue->fresh()->status, $issue->fresh()->assigned_to]);

        $this->actingAs($manager)->post("{$base}/resolve", ['comment' => 'Wrote it'])->assertSessionHas('success');
        // Recheck while the description is still empty: back to in progress.
        $this->actingAs($manager)->post("{$base}/recheck")->assertSessionHas('error');
        $this->assertSame('in_progress', $issue->fresh()->status);

        $item->update(['description' => 'Now it has one.']);
        $this->actingAs($manager)->post("{$base}/resolve");
        $this->actingAs($manager)->post("{$base}/recheck")->assertSessionHas('success');
        $this->assertSame('closed', $issue->fresh()->status);
        $this->assertSame(['open', 'in_progress', 'resolved', 'in_progress', 'resolved', 'closed'],
            $issue->events()->reorder('id')->pluck('to_status')->all());
    }

    public function test_a_dismissed_issue_is_not_raised_again_until_reopened(): void
    {
        $this->rule('Has description', 'description', 'required');
        $item = $this->item('DS-1');
        $checker = app(QualityChecker::class);
        $checker->check($item);
        $issue = $item->qualityIssues()->sole();
        $manager = $this->userWithRole('manager');

        $this->actingAs($manager)->post("/modules/item/quality-issues/{$issue->id}/dismiss", ['reason' => 'Accessory, sold in store only']);
        $checker->check($item);
        $this->assertSame(1, QualityIssue::count());
        $this->assertSame('dismissed', $issue->fresh()->status);
        $this->assertSame('Accessory, sold in store only', $issue->events()->where('to_status', 'dismissed')->value('comment'));

        $this->actingAs($manager)->post("/modules/item/quality-issues/{$issue->id}/reopen")->assertSessionHas('success');
        $this->assertSame('open', $issue->fresh()->status);
    }

    public function test_switching_a_rule_off_or_out_of_scope_closes_its_issues(): void
    {
        $rule = $this->rule('Web needs description', 'description', 'required', ['scope' => ['field' => 'available_in_ecommerce', 'in' => ['yes']]]);
        $item = $this->item('SC-1', ['available_in_ecommerce' => true]);
        $checker = app(QualityChecker::class);
        $checker->check($item);
        $this->assertSame(1, $item->qualityIssues()->live()->count());

        $item->update(['available_in_ecommerce' => false]);
        $checker->check($item);
        $this->assertSame(0, $item->qualityIssues()->live()->count());
        $this->assertNull($item->fresh()->quality_score, 'no rule applies, so no score');

        $item->update(['available_in_ecommerce' => true]);
        $checker->check($item);
        $rule->update(['is_active' => false]);
        $checker->check($item);
        $this->assertSame('Rule no longer applies', $item->qualityIssues()->latest('id')->first()->events()->value('comment'));
    }

    public function test_rules_screen_validates_parameters_and_reruns_checks(): void
    {
        $manager = $this->userWithRole('manager');
        $item = $this->item('RS-1');

        $this->actingAs($manager)->post('/modules/item/quality-rules', [
            'name' => 'Name length', 'field' => 'name', 'type' => 'length', 'severity' => 'warning', 'category' => 'Content',
        ])->assertSessionHasErrors('min');
        $this->actingAs($manager)->post('/modules/item/quality-rules', [
            'name' => 'Name length', 'field' => 'name', 'type' => 'length', 'severity' => 'warning', 'category' => 'Content',
            'min' => 60, 'max' => 50,
        ])->assertSessionHasErrors('max');

        $this->actingAs($manager)->post('/modules/item/quality-rules', [
            'name' => 'Name length', 'field' => 'name', 'type' => 'length', 'severity' => 'warning', 'category' => 'Content',
            'min' => 50, 'scope_field' => 'status', 'scope_values' => 'active, draft',
        ])->assertSessionHasNoErrors();

        $rule = QualityRule::where('name', 'Name length')->sole();
        $this->assertEquals(['min' => 50, 'scope' => ['field' => 'status', 'in' => ['active', 'draft']]], $rule->params);
        $this->assertSame(1, $item->qualityIssues()->count(), 'saving a rule re-checks the catalogue');

        $this->actingAs($manager)->delete("/modules/item/quality-rules/{$rule->id}")->assertSessionHas('error');
        $this->assertModelExists($rule);
    }

    public function test_staff_can_see_issues_but_not_act_on_them_or_edit_rules(): void
    {
        $this->rule('Has description', 'description', 'required');
        $item = $this->item('ST-1');
        app(QualityChecker::class)->check($item);
        $issue = $item->qualityIssues()->sole();
        $staff = $this->userWithRole('staff');

        $this->actingAs($staff)->get('/modules/item/quality-issues')
            ->assertInertia(fn ($p) => $p->component('item/quality-issues/Index')->has('issues.data', 1)->where('counts.open', 1));
        $this->actingAs($staff)->get("/modules/item/items/{$item->id}")
            ->assertInertia(fn ($p) => $p->has('quality.issues', 1)->where('assignees', []));
        $this->actingAs($staff)->post("/modules/item/quality-issues/{$issue->id}/dismiss", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($staff)->post('/modules/item/quality-rules/run')->assertForbidden();
    }

    public function test_default_rules_flag_the_sors_weaknesses_on_a_published_item(): void
    {
        $this->seed(QualityRuleSeeder::class);
        $this->actingAs($this->userWithRole('admin'))->post('/modules/item/items', $this->payload([
            'sku' => 'ZERO-1', 'selling_price' => 0, 'regular_price' => null, 'available_in_ecommerce' => true,
        ]))->assertSessionHasNoErrors(); // the baseline still accepts it ...

        $flagged = Item::where('sku', 'ZERO-1')->sole()->qualityIssues()->with('rule')->get()->pluck('rule.name');
        // ... but Item Quality now flags it (IQ-2, IQ-4, IQ-1).
        foreach (['Selling price above zero', 'At least one image', 'Specifications filled in', 'Full description'] as $expected) {
            $this->assertContains($expected, $flagged);
        }
    }
}
