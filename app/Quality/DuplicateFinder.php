<?php

namespace App\Quality;

use App\Models\Item;
use App\Models\QualityIssue;
use App\Models\QualityRule;
use Illuminate\Support\Facades\DB;

/**
 * Flags likely duplicate items for a person to confirm (CQARS DuplicateFinder, FR-Q5). Never merges anything.
 *
 * Two items match when:
 *  1. their names are the same after normalising (case, punctuation, spacing), or
 *  2. they share a brand and their names have the same words in a different order, or
 *  3. they share a brand and their names differ by at most 2 typing edits while the model numbers
 *     (every digit in the name) are identical, so "Set E149" and "Set E148" stay separate products.
 *
 * Duplicates are not counted in the quality score. A dismissed duplicate ("not the same product") stays dismissed.
 */
class DuplicateFinder
{
    public const TYPE = 'duplicate';

    private const MAX_EDITS = 2;

    private const MIN_LENGTH = 12;

    public static function normalise(string $text): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text)));
    }

    /** @return array{found: int, closed: int} */
    public function sync(?int $userId = null): array
    {
        $out = ['found' => 0, 'closed' => 0];
        $rule = QualityRule::where('type', self::TYPE)->where('is_active', true)->first();
        if (! $rule) {
            return $out;
        }

        $matches = $this->findMatches();

        DB::transaction(function () use ($rule, $matches, $userId, &$out) {
            $issues = QualityIssue::where('quality_rule_id', $rule->id)->where('status', '<>', 'closed')
                ->lockForUpdate()->get()->keyBy('item_id');

            foreach ($matches as $itemId => $others) {
                $message = $this->message($others);
                $issue = $issues->get($itemId);
                if (! $issue) {
                    $new = QualityIssue::create([
                        'item_id' => $itemId, 'quality_rule_id' => $rule->id, 'severity' => $rule->severity, 'message' => $message,
                    ]);
                    IssueService::log($new, null, 'open', $userId, $rule->name);
                    $out['found']++;
                } elseif ($issue->status !== 'dismissed' && $issue->message !== $message) {
                    $issue->update(['message' => $message]);
                }
            }

            foreach ($issues as $itemId => $issue) {
                if (! isset($matches[$itemId]) && in_array($issue->status, QualityIssue::LIVE, true)) {
                    IssueService::move($issue, 'closed', $userId, 'No longer a duplicate');
                    $out['closed']++;
                }
            }
        });

        return $out;
    }

    /**
     * Item id => list of [other item, reason]. Deleted items are left out.
     *
     * @return array<int, list<array{sku: string, name: string, why: string}>>
     */
    public function findMatches(): array
    {
        $items = Item::query()->orderBy('id')->get(['id', 'sku', 'name', 'brand_id'])->map(fn (Item $i) => [
            'id' => $i->id, 'sku' => $i->sku, 'name' => $i->name, 'brand' => $i->brand_id,
            'norm' => $n = self::normalise($i->name),
            'words' => $this->wordKey($n),
            'digits' => preg_replace('/\D+/', '', $n),
        ])->all();

        $matches = [];
        $add = function (array $a, array $b, string $why) use (&$matches) {
            $matches[$a['id']][$b['id']] ??= ['sku' => $b['sku'], 'name' => $b['name'], 'why' => $why];
            $matches[$b['id']][$a['id']] ??= ['sku' => $a['sku'], 'name' => $a['name'], 'why' => $why];
        };

        // 1. Same normalised name, any brand.
        foreach ($this->groupBy($items, fn ($i) => $i['norm']) as $group) {
            $this->pairs($group, fn ($a, $b) => $add($a, $b, 'same name'));
        }

        // 2 and 3 only compare items of the same brand, which keeps the pairwise step small.
        foreach ($this->groupBy(array_filter($items, fn ($i) => $i['brand'] !== null), fn ($i) => (string) $i['brand']) as $group) {
            $this->pairs($group, function ($a, $b) use ($add) {
                if ($a['norm'] === $b['norm']) {
                    return; // already matched as "same name"
                }
                if ($a['words'] === $b['words']) {
                    $add($a, $b, 'same words, different order');
                } elseif ($this->nearlySame($a, $b)) {
                    $add($a, $b, 'nearly the same name');
                }
            });
        }

        return array_map('array_values', $matches);
    }

    private function nearlySame(array $a, array $b): bool
    {
        return $a['digits'] === $b['digits']
            && min(strlen($a['norm']), strlen($b['norm'])) >= self::MIN_LENGTH
            && abs(strlen($a['norm']) - strlen($b['norm'])) <= self::MAX_EDITS
            && levenshtein($a['norm'], $b['norm']) <= self::MAX_EDITS;
    }

    private function wordKey(string $normalised): string
    {
        $words = explode(' ', $normalised);
        sort($words);

        return implode(' ', $words);
    }

    private function groupBy(array $items, callable $key): array
    {
        $groups = [];
        foreach ($items as $i) {
            $k = $key($i);
            if ($k !== '') {
                $groups[$k][] = $i;
            }
        }

        return array_filter($groups, fn ($g) => count($g) > 1);
    }

    private function pairs(array $group, callable $fn): void
    {
        $n = count($group);
        for ($x = 0; $x < $n; $x++) {
            for ($y = $x + 1; $y < $n; $y++) {
                $fn($group[$x], $group[$y]);
            }
        }
    }

    private function message(array $others): string
    {
        $shown = array_slice($others, 0, 3);
        $text = 'Possible duplicate of '.implode('; ', array_map(fn ($o) => "{$o['sku']} {$o['name']} ({$o['why']})", $shown));
        if (($more = count($others) - count($shown)) > 0) {
            $text .= " and {$more} more";
        }

        return mb_substr($text, 0, 500);
    }
}
