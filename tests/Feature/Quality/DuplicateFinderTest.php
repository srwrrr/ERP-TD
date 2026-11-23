<?php

namespace Tests\Feature\Quality;

use App\Models\Brand;
use App\Models\Item;
use App\Models\QualityIssue;
use App\Models\QualityRule;
use App\Quality\DuplicateFinder;
use App\Quality\QualityChecker;
use Tests\Feature\Baseline\BaselineTestCase;

/** Possible duplicates (FR-Q5, Sors weakness IQ-5): flagged for a person, never merged, not in the score. */
class DuplicateFinderTest extends BaselineTestCase
{
    private Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        QualityRule::create(['name' => 'Possible duplicate', 'field' => 'name', 'type' => 'duplicate', 'severity' => 'warning', 'category' => 'Content']);
        $this->brand = Brand::create(['name' => 'Nimbus', 'slug' => 'nimbus']);
    }

    private function named(string $sku, string $name, bool $withBrand = true): Item
    {
        return $this->item($sku, ['name' => $name, 'brand_id' => $withBrand ? $this->brand->id : null]);
    }

    private function flagged(): array
    {
        return QualityIssue::live()->with('item:id,sku')->get()->pluck('item.sku')->sort()->values()->all();
    }

    public function test_it_matches_same_name_reordered_words_and_typos_but_not_different_models(): void
    {
        $this->named('A1', 'Nimbus Wireless Mouse M200', false);
        $this->named('A2', 'nimbus  wireless-mouse m200', false);  // same name after normalising, even without a brand
        $this->named('B1', 'Nimbus Gaming Mouse G5');
        $this->named('B2', 'Gaming Mouse Nimbus G5');              // same words, other order, same brand
        $this->named('C1', 'Nimbus Mechanical Keyboard K75');
        $this->named('C2', 'Nimbus Mechanical Keyboad K75');       // one typo
        $this->named('D1', 'Nimbus PBT Keycap Set E149');
        $this->named('D2', 'Nimbus PBT Keycap Set E148');          // different model number: a different product

        app(DuplicateFinder::class)->sync();

        $this->assertSame(['A1', 'A2', 'B1', 'B2', 'C1', 'C2'], $this->flagged());
        $this->assertStringContainsString('C2 Nimbus Mechanical Keyboad K75 (nearly the same name)',
            Item::where('sku', 'C1')->sole()->qualityIssues()->value('message'));
    }

    public function test_reordered_words_need_the_same_brand(): void
    {
        $this->named('X1', 'Gaming Mouse Nimbus G5');
        $this->item('X2', ['name' => 'Nimbus Gaming Mouse G5', 'brand_id' => Brand::create(['name' => 'Other', 'slug' => 'other'])->id]);

        app(DuplicateFinder::class)->sync();
        $this->assertSame([], $this->flagged());
    }

    public function test_renaming_or_deleting_one_item_closes_both_issues(): void
    {
        $admin = $this->userWithRole('admin');
        $a = $this->named('R1', 'Nimbus Braided USB-C Cable C147');
        $this->named('R2', 'Nimbus Braided USB-C Cable C147');
        app(DuplicateFinder::class)->sync();
        $this->assertCount(2, $this->flagged());

        $this->actingAs($admin)->put("/modules/item/items/{$a->id}", [
            'name' => 'Nimbus Braided USB-C Cable C147 (2 m)', 'sku' => 'R1', 'type' => 'standard', 'status' => 'active',
            'unit' => 'pcs', 'selling_price' => 300, 'purchasing_price' => 200, 'reorder_level' => 0, 'brand_id' => $this->brand->id,
            'change_reason' => 'Correct cable price',
        ])->assertSessionHasNoErrors();
        $this->assertSame([], $this->flagged(), 'the rename takes effect on save');
        $this->assertSame('No longer a duplicate', QualityIssue::where('status', 'closed')->first()->events()->value('comment'));
    }

    public function test_a_dismissed_duplicate_stays_dismissed_and_does_not_affect_the_score(): void
    {
        QualityRule::create(['name' => 'Has description', 'field' => 'description', 'type' => 'required', 'severity' => 'error', 'category' => 'Content']);
        $a = $this->named('S1', 'Nimbus Portable SSD 1TB', false);
        $this->named('S2', 'Nimbus Portable SSD 1TB', false);
        $a->update(['description' => 'Fast.']);

        app(QualityChecker::class)->checkAll();
        $this->assertEquals(100, $a->fresh()->quality_score, 'the duplicate issue is not part of the score');
        $issue = $a->qualityIssues()->whereHas('rule', fn ($q) => $q->where('type', 'duplicate'))->sole();

        $this->actingAs($this->userWithRole('manager'))
            ->post("/modules/item/quality-issues/{$issue->id}/dismiss", ['reason' => 'Two separate listings on purpose'])
            ->assertSessionHas('success');
        app(QualityChecker::class)->checkAll();
        $this->assertSame('dismissed', $issue->fresh()->status);
        $this->assertSame(1, $a->qualityIssues()->whereHas('rule', fn ($q) => $q->where('type', 'duplicate'))->count());
    }

    public function test_recheck_of_a_resolved_duplicate_that_still_matches_goes_back_to_in_progress(): void
    {
        $manager = $this->userWithRole('manager');
        $a = $this->named('T1', 'Nimbus Access Point B137');
        $this->named('T2', 'Nimbus Access Point B137');
        app(DuplicateFinder::class)->sync();
        $issue = $a->qualityIssues()->sole();
        $base = "/modules/item/quality-issues/{$issue->id}";

        $this->actingAs($manager)->post("{$base}/assign", ['assigned_to' => $manager->id]);
        $this->actingAs($manager)->post("{$base}/resolve");
        $this->actingAs($manager)->post("{$base}/recheck")->assertSessionHas('error');
        $this->assertSame('in_progress', $issue->fresh()->status);
    }

    public function test_the_built_in_rule_can_be_tuned_but_not_deleted_or_retyped(): void
    {
        $manager = $this->userWithRole('manager');
        $rule = QualityRule::where('type', 'duplicate')->sole();

        $this->actingAs($manager)->put("/modules/item/quality-rules/{$rule->id}", [
            'name' => 'Possible duplicate', 'severity' => 'error', 'category' => 'Content', 'is_active' => true, 'type' => 'required',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['duplicate', 'error'], [$rule->fresh()->type, $rule->fresh()->severity]);

        $this->actingAs($manager)->delete("/modules/item/quality-rules/{$rule->id}")->assertSessionHas('error');
        $this->assertModelExists($rule);
    }
}
