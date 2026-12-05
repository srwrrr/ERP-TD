<?php

namespace App\Services;

/**
 * Checks variants built from attribute sets (FR-B3, as in Sors).
 *
 * A variant's combination says which value of each attribute set it is, e.g. Color = Black, Switch Type = Red.
 * The browser generates the combinations; this class checks what comes back before it is saved:
 *  1. every set and value exists (and is active);
 *  2. a set appears at most once in a combination;
 *  3. every required set (e.g. Color) is part of each combination;
 *  4. no two variants have the same combination;
 *  5. at most one variant is the default.
 *
 * Pure: no database access, so it can be unit-tested on plain arrays.
 */
class VariantCombinations
{
    /**
     * @param  list<array{combination?: ?list<array{set: string, value: string}>, is_default?: bool}>  $variants
     * @param  array<string, array{name: string, required: bool, values: list<string>}>  $sets  active sets by code
     * @return array<string, string> error message per form field, empty when everything is fine
     */
    public function errors(array $variants, array $sets): array
    {
        $errors = [];
        $seen = [];

        foreach (array_values($variants) as $i => $variant) {
            $combination = $variant['combination'] ?? null;
            if (! $combination) {
                continue; // typed in by hand: nothing to check
            }
            $field = "variants.{$i}.combination";
            $used = [];

            foreach ($combination as $part) {
                $set = $sets[$part['set']] ?? null;
                if (! $set) {
                    $errors[$field] ??= "Unknown attribute set \"{$part['set']}\".";
                } elseif (! in_array($part['value'], $set['values'], true)) {
                    $errors[$field] ??= "\"{$part['value']}\" is not a value of {$set['name']}.";
                } elseif (isset($used[$part['set']])) {
                    $errors[$field] ??= "{$set['name']} is used twice.";
                }
                $used[$part['set']] = true;
            }

            foreach ($sets as $code => $set) {
                if ($set['required'] && ! isset($used[$code])) {
                    $errors[$field] ??= "Every variant needs a {$set['name']} ({$set['name']} is a required attribute).";
                }
            }

            $key = $this->key($combination);
            if (isset($seen[$key])) {
                $errors[$field] ??= 'Same combination as variant '.($seen[$key] + 1).'.';
            }
            $seen[$key] ??= $i;
        }

        if (count(array_filter($variants, fn ($v) => ! empty($v['is_default']))) > 1) {
            $errors['variants'] = 'Only one variant can be the default.';
        }

        return $errors;
    }

    /** Same combination regardless of the order the sets were picked in. */
    private function key(array $combination): string
    {
        $pairs = array_map(fn ($p) => mb_strtolower($p['set'].'='.$p['value']), $combination);
        sort($pairs);

        return implode('|', $pairs);
    }
}
