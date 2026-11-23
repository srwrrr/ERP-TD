<?php

namespace Tests\Feature\Quality;

use App\Models\Brand;
use App\Models\Item;
use App\Models\QualityIssue;
use App\Models\QualityRule;
use App\Quality\QualityChecker;
use Tests\Feature\Baseline\BaselineTestCase;

/** Quality Dashboard and exports (FR-Q9) and consistent counts across screens (FR-Q10; Sors IC-1, IC-2). */
class DashboardAndCountsTest extends BaselineTestCase
{
    public function test_stock_counts_agree_on_every_screen_and_add_up(): void
    {
        $fs = $this->warehouseIn('FS', 'FS-1');
        $ut = $this->warehouseIn('UT', 'UT-1');
        $none = $this->item('NONE', ['reorder_level' => 2]);                 // no stock rows at all -> out of stock
        $empty = $this->item('EMPTY', ['reorder_level' => 2]);
        $this->stock($fs, $empty, 0);                                          // a zero line -> out of stock
        $split = $this->item('SPLIT', ['reorder_level' => 2]);
        $this->stock($fs, $split, 0);
        $this->stock($ut, $split, 9);                                          // empty in FS, stocked in UT -> in stock
        $low = $this->item('LOW', ['reorder_level' => 5]);
        $this->stock($ut, $low, 3);                                            // low
        $this->item('SERVICE', ['is_track_inventory' => false]);              // not counted at all

        for ($i = 0; $i < 7; $i++) {                                           // more than the dashboard's 6-row list
            $this->stock($ut, $this->item("L{$i}", ['reorder_level' => 10]), 1);
        }

        $admin = $this->userWithRole('admin', ['FS', 'UT']);
        $expected = ['out_of_stock' => 2, 'low_stock' => 8];

        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn ($p) => $p
            ->where('cards.out_of_stock', $expected['out_of_stock'])->where('cards.low_stock', $expected['low_stock'])->has('lowStock', 6));
        $this->actingAs($admin)->get('/modules/item/items')->assertInertia(fn ($p) => $p
            ->where('summary.out_of_stock', $expected['out_of_stock'])->where('summary.low_stock', $expected['low_stock']));
        $this->actingAs($admin)->get('/modules/inventory/stock-summary')->assertInertia(fn ($p) => $p
            ->where('totals.out_of_stock', $expected['out_of_stock'])->where('totals.low_stock', $expected['low_stock'])
            ->where('totals.tracked', 11)->where('totals.in_stock', 1)
            ->where('totals.out_of_stock_lines', 2)); // lines, not items: shown separately and labelled as such
    }

    public function test_brand_counts_add_up(): void
    {
        Brand::create(['name' => 'A', 'slug' => 'a', 'is_active' => true]);
        Brand::create(['name' => 'B', 'slug' => 'b', 'is_active' => false]);
        Brand::create(['name' => 'C', 'slug' => 'c', 'is_active' => true]);

        $this->actingAs($this->userWithRole('admin'))->get('/modules/item/brand')
            ->assertInertia(fn ($p) => $p->where('stats', ['total' => 3, 'active' => 2, 'inactive' => 1]));
    }

    public function test_the_dashboard_figures_match_the_issue_queue(): void
    {
        QualityRule::create(['name' => 'Has description', 'field' => 'description', 'type' => 'required', 'severity' => 'error', 'category' => 'Content']);
        QualityRule::create(['name' => 'Has weight', 'field' => 'weight_kg', 'type' => 'required', 'severity' => 'warning', 'category' => 'Logistics']);
        $this->item('Q1', ['available_in_ecommerce' => true]);
        $this->item('Q2', ['description' => 'Fine.', 'weight_kg' => 1]);
        $gone = $this->item('Q3');
        app(QualityChecker::class)->checkAll();
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)->delete("/modules/item/items/{$gone->id}");
        $this->assertSame(0, QualityIssue::live()->where('item_id', $gone->id)->count(), 'a deleted item\'s issues are closed');

        $this->actingAs($admin)->get('/modules/item/quality-dashboard')->assertInertia(fn ($p) => $p
            ->component('item/quality-dashboard/Index')
            ->where('summary.items', 2)->where('summary.open_errors', 1)->where('summary.open_warnings', 1)
            ->where('summary.perfect', 1)->where('summary.blocked', 1)
            ->where('distribution.0', ['band' => '0–49', 'items' => 1])->where('distribution.4', ['band' => '100', 'items' => 1])
            ->where('blocked.0.reason', '1 error-level issue(s)')
            ->has('weekly', 8)->where('weekly.7.opened', 4)->where('weekly.7.closed', 2));

        // The queue counts the same issues: 2 live (1 error + 1 warning).
        $this->actingAs($admin)->get('/modules/item/quality-issues')
            ->assertInertia(fn ($p) => $p->where('counts.open', 2)->where('counts.closed', 2));
    }

    public function test_the_exports_match_the_screen_and_need_permission(): void
    {
        QualityRule::create(['name' => 'Has description', 'field' => 'description', 'type' => 'required', 'severity' => 'error', 'category' => 'Content']);
        app(QualityChecker::class)->check($this->item('EX-1', ['name' => 'Keyboard, "Pro"']));

        $csv = $this->actingAs($this->userWithRole('manager'))->get('/modules/item/quality-dashboard/export/items')
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
        $lines = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));
        $this->assertSame('SKU', $lines[0][0]);
        $this->assertSame(['EX-1', 'Keyboard, "Pro"', '0.00', '1', '0'], array_slice($lines[1], 0, 5), 'quotes and commas survive');

        $issues = $this->actingAs($this->userWithRole('manager'))->get('/modules/item/quality-dashboard/export/issues')->streamedContent();
        $this->assertStringContainsString('Description is empty', $issues);

        $this->actingAs($this->userWithRole('staff'))->get('/modules/item/quality-dashboard')->assertOk();
        $this->actingAs($this->userWithRole('staff'))->get('/modules/item/quality-dashboard/export/items')->assertForbidden();
        $this->actingAs($this->userWithRole('manager'))->get('/modules/item/quality-dashboard/export/other')->assertNotFound();
    }
}
