<?php

namespace App\Console\Commands;

use App\Evaluation\SyntheticCatalog;
use App\Models\Item;
use App\Models\QualityIssue;
use App\Models\QualityRule;
use App\Models\Role;
use App\Models\User;
use App\Quality\DuplicateFinder;
use App\Quality\InvalidTransition;
use App\Quality\QualityChecker;
use App\Quality\ReviewWorkflow;
use Database\Seeders\QualityRuleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Item Quality evaluation (the ERP-TD version of CQARS bin/evaluate.php).
 *
 * 1. Build a synthetic catalogue with known defects and decoys (SyntheticCatalog).
 * 2. Run the real checker and duplicate finder; compare the issues raised with the ground truth:
 *    precision, recall and F1, overall and per defect type, plus false alarms on decoys.
 * 3. Publish comparison on the same items: Sors baseline (gate off) vs Item Quality (gate on, every item
 *    submitted by one user and approved by another).
 * 4. Time the checks.
 *
 * Everything runs inside a transaction that is rolled back: the database is left exactly as it was.
 * Results are written to storage/app/evaluation/<timestamp>/ for the report.
 */
class EvaluateItemQuality extends Command
{
    protected $signature = 'quality:evaluate
        {--items=300 : Items to generate (duplicate copies come on top)}
        {--defect-rate=0.4 : Share of items with planted defects}
        {--decoy-rate=0.15 : Share of items that are valid but look suspicious}
        {--blind-rate=0.08 : Share of items with a problem no rule is designed to catch}
        {--seed=2026 : Random seed; the same seed always gives the same catalogue}';

    protected $description = 'Measure Item Quality against a synthetic catalogue with known defects (precision / recall, baseline vs Item Quality)';

    public function handle(QualityChecker $checker, DuplicateFinder $duplicates, ReviewWorkflow $review): int
    {
        $seed = (int) $this->option('seed');
        $catalog = new SyntheticCatalog($seed);
        $results = null;

        DB::beginTransaction();
        try {
            config(['quality.publish_gate' => true]);
            (new QualityRuleSeeder)->run(); // the default rules, as shipped
            $rules = QualityRule::where('is_active', true)->get();

            $catalog->build((int) $this->option('items'), (float) $this->option('defect-rate'), (float) $this->option('decoy-rate'),
                (float) $this->option('blind-rate'));
            $items = Item::whereIn('sku', $catalog->skus)->get();

            // 2. Detection
            $started = hrtime(true);
            foreach ($items as $item) {
                $checker->check($item);
            }
            $checkMs = (hrtime(true) - $started) / 1e6;
            $started = hrtime(true);
            $duplicates->sync();
            $dupMs = (hrtime(true) - $started) / 1e6;

            $found = QualityIssue::query()->live()->whereIn('item_id', $items->pluck('id'))
                ->with(['item:id,sku', 'rule:id,name,severity'])->get()
                ->map(fn ($i) => ['sku' => $i->item->sku, 'rule' => $i->rule->name])->all();
            $detection = $this->score($catalog, $found);

            // 3. Publishing: baseline vs Item Quality, on the same items
            $publish = $this->publishComparison($catalog, $items, $rules, $review);

            $results = [
                'run' => [
                    'at' => now()->toIso8601String(), 'seed' => $seed, 'items' => count($catalog->skus),
                    'generated' => (int) $this->option('items'), 'defect_rate' => (float) $this->option('defect-rate'),
                    'decoy_rate' => (float) $this->option('decoy-rate'), 'rules' => $rules->count(),
                    'planted_defects' => array_sum(array_map('count', $catalog->plantedBySku)),
                    'expected_flags' => count(array_unique(array_map(fn ($g) => "{$g['sku']}|{$g['rule']}", $catalog->groundTruth))),
                    'decoys' => count($catalog->decoys), 'blind_spot_items' => count($catalog->blindSpots),
                ],
                'detection' => $detection,
                'publishing' => $publish,
                'timing' => [
                    'check_ms_total' => round($checkMs, 1), 'check_ms_per_item' => round($checkMs / max(1, $items->count()), 2),
                    'duplicate_scan_ms' => round($dupMs, 1),
                ],
            ];
        } finally {
            DB::rollBack(); // nothing from the evaluation stays in the database
        }

        $dir = $this->write($results, $catalog);
        $this->report($results, $dir);

        return self::SUCCESS;
    }

    /** Compare raised issues with the ground truth at the level of (item, rule). */
    private function score(SyntheticCatalog $catalog, array $found): array
    {
        $key = fn ($r) => "{$r['sku']}|{$r['rule']}";
        $expected = [];
        foreach ($catalog->groundTruth as $g) {
            $expected[$key($g)][] = $g['defect'];
        }
        // Issues on blind-spot items are reported separately (below), not counted as false positives.
        $flaggedBlind = [];
        foreach ($found as $f) {
            if (isset($catalog->blindSpots[$f['sku']])) {
                $flaggedBlind[$f['sku']] = true;
            }
        }
        $found = array_filter($found, fn ($f) => ! isset($catalog->blindSpots[$f['sku']]));
        $raised = array_fill_keys(array_map($key, $found), true);
        $blind = [];
        foreach (SyntheticCatalog::BLIND_SPOTS as $type => $why) {
            $skus = array_keys(array_filter($catalog->blindSpots, fn ($t) => $t === $type));
            $blind[$type] = ['why' => $why, 'items' => count($skus), 'flagged_by_any_rule' => count(array_intersect_key($flaggedBlind, array_flip($skus)))];
        }

        $tp = array_intersect_key($expected, $raised);
        $fn = array_diff_key($expected, $raised);
        $fp = array_diff_key($raised, $expected);

        // Per defect type: how many planted flags were raised.
        $perDefect = [];
        foreach (SyntheticCatalog::DEFECTS as $defect => [$ruleNames, $weakness]) {
            $want = array_filter($expected, fn ($defects) => in_array($defect, $defects, true));
            $hit = array_intersect_key($want, $raised);
            $perDefect[$defect] = ['weakness' => $weakness, 'rules' => implode(' + ', $ruleNames),
                'expected' => count($want), 'detected' => count($hit), 'missed' => count($want) - count($hit),
                'recall' => count($want) ? round(count($hit) / count($want), 3) : null];
        }

        // Decoys: any issue on a decoy item is a false alarm.
        $decoyFlags = array_filter(array_keys($fp), fn ($k) => isset($catalog->decoys[explode('|', $k)[0]]));
        $perDecoy = [];
        foreach (SyntheticCatalog::DECOYS as $decoy => $why) {
            $skus = array_keys(array_filter($catalog->decoys, fn ($d) => $d === $decoy));
            $flagged = array_unique(array_map(fn ($k) => explode('|', $k)[0], array_filter($decoyFlags, fn ($k) => in_array(explode('|', $k)[0], $skus, true))));
            $perDecoy[$decoy] = ['why' => $why, 'items' => count($skus), 'falsely_flagged' => count($flagged)];
        }

        $precision = count($raised) ? count($tp) / count($raised) : 1.0;
        $recall = count($expected) ? count($tp) / count($expected) : 1.0;

        return [
            'true_positives' => count($tp), 'false_positives' => count($fp), 'false_negatives' => count($fn),
            'precision' => round($precision, 3), 'recall' => round($recall, 3),
            'f1' => $precision + $recall > 0 ? round(2 * $precision * $recall / ($precision + $recall), 3) : 0.0,
            'per_defect' => $perDefect,
            'decoys' => $perDecoy,
            'blind_spots' => $blind,
            'false_positive_list' => array_values(array_keys($fp)),
            'false_negative_list' => array_values(array_keys($fn)),
        ];
    }

    private function publishComparison(SyntheticCatalog $catalog, $items, $rules, ReviewWorkflow $review): array
    {
        $severity = $rules->pluck('severity', 'name');
        $errorSkus = collect($catalog->groundTruth)->filter(fn ($g) => ($severity[$g['rule']] ?? null) === 'error')->pluck('sku')->unique();
        $warningOnlySkus = collect($catalog->plantedBySku)->keys()->diff($errorSkus);
        $online = $items->where('available_in_ecommerce', true);
        $clean = $online->reject(fn ($i) => isset($catalog->plantedBySku[$i->sku]) || isset($catalog->blindSpots[$i->sku]));
        $blindSkus = collect(array_keys($catalog->blindSpots));

        $count = function () use ($items, $errorSkus, $warningOnlySkus, $clean, $blindSkus) {
            $live = Item::whereIn('id', $items->pluck('id'))->whereNotNull('published_at')->pluck('sku');

            return [
                'live' => $live->count(),
                'with_error_defects_live' => $live->intersect($errorSkus)->count(),
                'with_warning_defects_only_live' => $live->intersect($warningOnlySkus)->count(),
                'blind_spot_live' => $live->intersect($blindSkus)->count(),
                'clean_live' => $live->intersect($clean->pluck('sku'))->count(),
            ];
        };

        // Sors baseline: ticking "Available online" is publishing.
        config(['quality.publish_gate' => false]);
        foreach ($items as $item) {
            $review->enforce($item->fresh());
        }
        $baseline = $count();
        Item::whereIn('id', $items->pluck('id'))->update(['published_at' => null, 'review_status' => 'draft']);

        // Item Quality: every online item is submitted by one person and approved by another.
        config(['quality.publish_gate' => true]);
        $managerRole = Role::where('slug', 'manager')->value('id');
        $editor = User::create(['name' => 'Eval Editor', 'email' => 'eval.editor@example.test', 'password' => 'x', 'role_id' => $managerRole, 'status' => 'active']);
        $reviewer = User::create(['name' => 'Eval Reviewer', 'email' => 'eval.reviewer@example.test', 'password' => 'x', 'role_id' => $managerRole, 'status' => 'active']);
        $refusedAtSubmit = 0;
        foreach ($online as $item) {
            $item = $item->fresh();
            try {
                $review->submit($item, $editor);
                $review->approve($item->fresh(), $reviewer);
            } catch (InvalidTransition) {
                $refusedAtSubmit++;
            }
        }
        $gated = $count();

        return [
            'online_items' => $online->count(),
            'items_with_error_defects' => $errorSkus->count(),
            'items_with_warning_defects_only' => $warningOnlySkus->count(),
            'clean_online_items' => $clean->count(),
            'blind_spot_items' => $blindSkus->count(),
            'baseline' => $baseline,
            'item_quality' => $gated + ['refused_at_submit' => $refusedAtSubmit],
        ];
    }

    private function write(array $results, SyntheticCatalog $catalog): string
    {
        $dir = 'evaluation/'.now()->format('Y-m-d_His')."_seed{$results['run']['seed']}";
        $disk = Storage::disk('local');
        $disk->put("{$dir}/results.json", json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $csv = fn (array $rows) => implode("\n", array_map(fn ($r) => implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $r)), $rows))."\n";
        $disk->put("{$dir}/ground_truth.csv", $csv([['sku', 'rule', 'defect'], ...array_map('array_values', $catalog->groundTruth)]));
        $disk->put("{$dir}/per_defect.csv", $csv([['defect', 'sors_weakness', 'rules', 'expected', 'detected', 'missed', 'recall'],
            ...array_map(fn ($d, $r) => [$d, $r['weakness'], $r['rules'], $r['expected'], $r['detected'], $r['missed'], $r['recall']],
                array_keys($results['detection']['per_defect']), $results['detection']['per_defect'])]));
        $disk->put("{$dir}/decoys.csv", $csv([['sku', 'decoy'], ...array_map(fn ($s, $d) => [$s, $d], array_keys($catalog->decoys), $catalog->decoys)]));

        return $disk->path($dir);
    }

    private function report(array $r, string $dir): void
    {
        $d = $r['detection'];
        $this->info("Item Quality evaluation: {$r['run']['items']} items (seed {$r['run']['seed']}), {$r['run']['rules']} rules, "
            ."{$r['run']['planted_defects']} planted defects, {$r['run']['expected_flags']} expected flags, {$r['run']['decoys']} decoys");
        $this->newLine();
        $this->table(['true pos.', 'false pos.', 'false neg.', 'precision', 'recall', 'F1'],
            [[$d['true_positives'], $d['false_positives'], $d['false_negatives'], $d['precision'], $d['recall'], $d['f1']]]);
        $this->table(['defect', 'Sors', 'expected', 'detected', 'missed', 'recall'],
            collect($d['per_defect'])->map(fn ($x, $k) => [$k, $x['weakness'], $x['expected'], $x['detected'], $x['missed'], $x['recall'] ?? '-'])->values()->all());
        $this->table(['decoy', 'items', 'falsely flagged'],
            collect($d['decoys'])->map(fn ($x, $k) => [$k, $x['items'], $x['falsely_flagged']])->values()->all());

        $this->table(['blind spot (no rule for it)', 'items', 'flagged by any rule'],
            collect($d['blind_spots'])->map(fn ($x, $k) => [$k, $x['items'], $x['flagged_by_any_rule']])->values()->all());

        $p = $r['publishing'];
        $this->table(['on the website', 'Sors baseline', 'Item Quality'], [
            ["items with error-level defects (of {$p['items_with_error_defects']})", $p['baseline']['with_error_defects_live'], $p['item_quality']['with_error_defects_live']],
            ["items with warning-level defects only (of {$p['items_with_warning_defects_only']})", $p['baseline']['with_warning_defects_only_live'], $p['item_quality']['with_warning_defects_only_live']],
            ["items with a blind-spot problem (of {$p['blind_spot_items']})", $p['baseline']['blind_spot_live'], $p['item_quality']['blind_spot_live']],
            ["clean items (of {$p['clean_online_items']})", $p['baseline']['clean_live'], $p['item_quality']['clean_live']],
            ['all live items', $p['baseline']['live'], $p['item_quality']['live']],
        ]);
        $this->line("Checks: {$r['timing']['check_ms_per_item']} ms per item; duplicate scan {$r['timing']['duplicate_scan_ms']} ms.");
        if ($d['false_positive_list'] || $d['false_negative_list']) {
            $this->warn('False positives: '.(implode(', ', array_slice($d['false_positive_list'], 0, 10)) ?: 'none'));
            $this->warn('False negatives: '.(implode(', ', array_slice($d['false_negative_list'], 0, 10)) ?: 'none'));
        }
        $this->newLine();
        $this->line("Results written to {$dir}");
    }
}
