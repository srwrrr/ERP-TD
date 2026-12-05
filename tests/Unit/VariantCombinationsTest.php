<?php

namespace Tests\Unit;

use App\Services\VariantCombinations;
use PHPUnit\Framework\TestCase;

/** The variant rules are pure, so they are checked on plain arrays without a database. */
class VariantCombinationsTest extends TestCase
{
    private array $sets = [
        'color' => ['name' => 'Color', 'required' => true, 'values' => ['Black', 'White']],
        'switch' => ['name' => 'Switch Type', 'required' => false, 'values' => ['Red', 'Brown']],
    ];

    private function errors(array $variants): array
    {
        return (new VariantCombinations)->errors($variants, $this->sets);
    }

    private function v(array $pairs, bool $default = false): array
    {
        return ['combination' => array_map(fn ($set, $value) => compact('set', 'value'), array_keys($pairs), $pairs), 'is_default' => $default];
    }

    public function test_valid_combinations_pass(): void
    {
        $this->assertSame([], $this->errors([
            $this->v(['color' => 'Black', 'switch' => 'Red'], true),
            $this->v(['color' => 'Black', 'switch' => 'Brown']),
            $this->v(['color' => 'White']),
        ]));
    }

    public function test_variants_typed_by_hand_are_not_checked(): void
    {
        $this->assertSame([], $this->errors([['name' => 'Anything', 'combination' => null], ['name' => 'Other']]));
    }

    public function test_unknown_set_and_unknown_value_are_rejected(): void
    {
        $errors = $this->errors([$this->v(['color' => 'Black', 'size' => 'XL']), $this->v(['color' => 'Pink'])]);

        $this->assertSame('Unknown attribute set "size".', $errors['variants.0.combination']);
        $this->assertSame('"Pink" is not a value of Color.', $errors['variants.1.combination']);
    }

    public function test_required_set_must_be_in_every_combination(): void
    {
        $errors = $this->errors([$this->v(['switch' => 'Red'])]);

        $this->assertStringContainsString('Every variant needs a Color', $errors['variants.0.combination']);
    }

    public function test_a_set_cannot_be_used_twice(): void
    {
        $variant = ['combination' => [['set' => 'color', 'value' => 'Black'], ['set' => 'color', 'value' => 'White']]];

        $this->assertSame('Color is used twice.', $this->errors([$variant])['variants.0.combination']);
    }

    public function test_duplicate_combination_is_rejected_whatever_the_order(): void
    {
        $errors = $this->errors([
            $this->v(['color' => 'Black', 'switch' => 'Red']),
            $this->v(['switch' => 'Red', 'color' => 'Black']),
        ]);

        $this->assertSame('Same combination as variant 1.', $errors['variants.1.combination']);
        $this->assertArrayNotHasKey('variants.0.combination', $errors);
    }

    public function test_only_one_default(): void
    {
        $errors = $this->errors([$this->v(['color' => 'Black'], true), $this->v(['color' => 'White'], true)]);

        $this->assertSame('Only one variant can be the default.', $errors['variants']);
    }
}
