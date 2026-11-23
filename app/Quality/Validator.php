<?php

namespace App\Quality;

use App\Models\QualityRule;

/**
 * Pure rule evaluation, no database access (ported from CQARS Validator).
 *
 * A rule is ['field' => ..., 'type' => ..., 'params' => [...]]; data is an ItemSnapshot array.
 *
 * Difference from CQARS: length, word-count, range, value and URL rules pass on an empty value. Emptiness is the
 * job of the "required" rule, so one missing field raises one issue rather than two.
 */
final class Validator
{
    public function check(array $rule, array $data): CheckResult
    {
        $field = (string) ($rule['field'] ?? '');
        $params = (array) ($rule['params'] ?? []);
        $value = $data[$field] ?? null;
        $label = QualityRule::FIELDS[$field] ?? $field;

        return match ($rule['type'] ?? null) {
            'required' => $this->isEmpty($value) ? CheckResult::fail("{$label} is empty") : CheckResult::pass(),
            'length' => $this->length($label, $value, $params['min'] ?? null, $params['max'] ?? null),
            'word_count' => $this->words($label, $value, $params['min'] ?? null, $params['max'] ?? null),
            'numeric_range' => $this->range($label, $value, $params['min'] ?? null, $params['max'] ?? null),
            'not_above_field' => $this->notAbove($label, $value, (string) ($params['other'] ?? ''), $data),
            'min_count' => $this->count($label, $value, (int) ($params['min'] ?? 1)),
            'allowed_values' => $this->allowed($label, $value, (array) ($params['values'] ?? [])),
            'valid_url' => $this->url($label, $value),
            'img_alt' => $this->imageAlt($value),
            'specs_filled' => $this->specs($value),
            default => CheckResult::fail("Unknown rule type '{$rule['type']}'"),
        };
    }

    /**
     * Optional scope in params: {"scope": {"field": "categories", "in": ["Keyboards"]}} or "not_in".
     * For a list field (categories) "in" means any value matches. A scope field missing from the data does not exclude.
     */
    public function applies(array $rule, array $data): bool
    {
        $scope = $rule['params']['scope'] ?? null;
        if (! is_array($scope) || ! isset($scope['field']) || ! array_key_exists($scope['field'], $data)) {
            return true;
        }
        $norm = fn ($v) => mb_strtolower(trim((string) $v));
        $have = array_map($norm, (array) $data[$scope['field']]);
        if (isset($scope['in'])) {
            return (bool) array_intersect($have, array_map($norm, (array) $scope['in']));
        }
        if (isset($scope['not_in'])) {
            return ! array_intersect($have, array_map($norm, (array) $scope['not_in']));
        }

        return true;
    }

    private function isEmpty(mixed $value): bool
    {
        return match (true) {
            $value === null => true,
            is_array($value) => count($value) === 0,
            is_string($value) => trim($value) === '',
            default => false,
        };
    }

    private function plain(mixed $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function length(string $label, mixed $value, mixed $min, mixed $max): CheckResult
    {
        if ($this->isEmpty($value)) {
            return CheckResult::pass();
        }
        $len = mb_strlen($this->plain($value));

        return match (true) {
            $min !== null && $len < (int) $min => CheckResult::fail("{$label} has {$len} characters, minimum is {$min}"),
            $max !== null && $len > (int) $max => CheckResult::fail("{$label} has {$len} characters, maximum is {$max}"),
            default => CheckResult::pass(),
        };
    }

    private function words(string $label, mixed $value, mixed $min, mixed $max): CheckResult
    {
        if ($this->isEmpty($value)) {
            return CheckResult::pass();
        }
        $words = count(preg_split('/\s+/u', $this->plain($value), -1, PREG_SPLIT_NO_EMPTY));

        return match (true) {
            $min !== null && $words < (int) $min => CheckResult::fail("{$label} has {$words} words, minimum is {$min}"),
            $max !== null && $words > (int) $max => CheckResult::fail("{$label} has {$words} words, maximum is {$max}"),
            default => CheckResult::pass(),
        };
    }

    private function range(string $label, mixed $value, mixed $min, mixed $max): CheckResult
    {
        if ($value === null || $value === '') {
            return CheckResult::pass();
        }
        $n = (float) $value;

        return match (true) {
            $min !== null && $n < (float) $min => CheckResult::fail("{$label} is {$this->num($n)}, minimum is {$this->num((float) $min)}"),
            $max !== null && $n > (float) $max => CheckResult::fail("{$label} is {$this->num($n)}, maximum is {$this->num((float) $max)}"),
            default => CheckResult::pass(),
        };
    }

    private function notAbove(string $label, mixed $value, string $other, array $data): CheckResult
    {
        $limit = $data[$other] ?? null;
        if ($value === null || $limit === null || $value === '' || $limit === '') {
            return CheckResult::pass(); // nothing to compare
        }
        $otherLabel = QualityRule::FIELDS[$other] ?? $other;

        return (float) $value > (float) $limit
            ? CheckResult::fail("{$label} ({$this->num((float) $value)}) is above {$otherLabel} ({$this->num((float) $limit)})")
            : CheckResult::pass();
    }

    private function count(string $label, mixed $value, int $min): CheckResult
    {
        $n = is_array($value) ? count($value) : ($this->isEmpty($value) ? 0 : 1);

        return $n < $min ? CheckResult::fail("{$label}: {$n} given, at least {$min} expected") : CheckResult::pass();
    }

    private function allowed(string $label, mixed $value, array $values): CheckResult
    {
        if ($this->isEmpty($value)) {
            return CheckResult::pass();
        }
        $text = trim((string) $value);

        return in_array($text, $values, true)
            ? CheckResult::pass()
            : CheckResult::fail("{$label} is '{$text}', expected one of: ".implode(', ', $values));
    }

    private function url(string $label, mixed $value): CheckResult
    {
        if ($this->isEmpty($value)) {
            return CheckResult::pass();
        }
        $text = trim((string) $value);
        $ok = filter_var($text, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($text, PHP_URL_SCHEME)), ['http', 'https'], true);

        return $ok ? CheckResult::pass() : CheckResult::fail("{$label} is not a valid http(s) link");
    }

    /** $value is the list of alt texts of the item's images. */
    private function imageAlt(mixed $value): CheckResult
    {
        $missing = count(array_filter((array) $value, fn ($alt) => trim((string) $alt) === ''));

        return $missing === 0 ? CheckResult::pass() : CheckResult::fail("{$missing} image(s) have no alt text");
    }

    /** $value is the list of ['label' => ..., 'value' => ...] specification rows. */
    private function specs(mixed $value): CheckResult
    {
        $rows = (array) $value;
        if (! $rows) {
            return CheckResult::fail('No specifications entered');
        }
        $empty = array_values(array_filter($rows, fn ($r) => trim((string) ($r['value'] ?? '')) === ''));
        if (! $empty) {
            return CheckResult::pass();
        }
        $names = implode(', ', array_slice(array_column($empty, 'label'), 0, 3)).(count($empty) > 3 ? ', …' : '');

        return CheckResult::fail(count($empty).' of '.count($rows)." specification rows are empty ({$names})");
    }

    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ','), '0'), '.');
    }
}
