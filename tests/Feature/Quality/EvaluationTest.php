<?php

namespace Tests\Feature\Quality;

use App\Models\ApprovalRequest;
use App\Models\Item;
use App\Models\QualityIssue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Baseline\BaselineTestCase;

/** The evaluation command (quality:evaluate) runs end to end, writes its files and leaves the database untouched. */
class EvaluationTest extends BaselineTestCase
{
    public function test_the_evaluation_scores_the_rules_and_rolls_everything_back(): void
    {
        Storage::fake('local');
        $before = [Item::withTrashed()->count(), QualityIssue::count(), ApprovalRequest::count()];

        $this->artisan('quality:evaluate', ['--items' => 60, '--seed' => 11])->assertSuccessful();

        $this->assertSame($before, [Item::withTrashed()->count(), QualityIssue::count(), ApprovalRequest::count()], 'nothing stays in the database');

        $dir = Storage::disk('local')->directories('evaluation')[0];
        $results = json_decode(Storage::disk('local')->get("{$dir}/results.json"), true);
        $this->assertGreaterThan(0, $results['run']['expected_flags']);
        $this->assertSame(1, $results['detection']['recall'] <=> 0.9, 'recall above 0.9');
        $this->assertSame(0, $results['detection']['false_positives']);
        $this->assertSame(0, $results['publishing']['item_quality']['with_error_defects_live'], 'the gate keeps every error-level defect off the website');
        $this->assertSame($results['publishing']['items_with_error_defects'], $results['publishing']['baseline']['with_error_defects_live'], 'the Sors baseline publishes them all');
        Storage::disk('local')->assertExists(["{$dir}/ground_truth.csv", "{$dir}/per_defect.csv", "{$dir}/decoys.csv"]);
    }
}
