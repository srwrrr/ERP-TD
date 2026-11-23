<?php

namespace Tests\Unit\Quality;

use App\Quality\Scorer;
use App\Quality\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The rule engine is pure, so each rule type is checked without a database. */
class ValidatorTest extends TestCase
{
    public static function cases(): array
    {
        $r = fn ($field, $type, $params = []) => compact('field', 'type', 'params');

        return [
            'required: blank text fails' => [$r('description', 'required'), ['description' => '   '], false],
            'required: empty list fails' => [$r('key_features', 'required'), ['key_features' => []], false],
            'required: zero is a value' => [$r('weight_kg', 'required'), ['weight_kg' => '0.000'], true],
            'length: too short' => [$r('name', 'length', ['min' => 10]), ['name' => 'Mouse'], false],
            'length: html is not counted' => [$r('name', 'length', ['max' => 5]), ['name' => '<b>Mouse</b>'], true],
            'length: empty is left to required' => [$r('name', 'length', ['min' => 10]), ['name' => ''], true],
            'word count: too few' => [$r('description', 'word_count', ['min' => 5]), ['description' => 'one two three'], false],
            'word count: within' => [$r('description', 'word_count', ['min' => 2, 'max' => 3]), ['description' => "one\n two  three"], true],
            'range: zero price fails' => [$r('selling_price', 'numeric_range', ['min' => 0.01]), ['selling_price' => '0.00'], false],
            'range: missing value skipped' => [$r('weight_kg', 'numeric_range', ['min' => 0.01]), ['weight_kg' => null], true],
            'not above: selling over regular' => [$r('selling_price', 'not_above_field', ['other' => 'regular_price']),
                ['selling_price' => '16500.00', 'regular_price' => '16000.00'], false],
            'not above: no regular price' => [$r('selling_price', 'not_above_field', ['other' => 'regular_price']),
                ['selling_price' => '16500.00', 'regular_price' => null], true],
            'min count: no images' => [$r('images', 'min_count', ['min' => 1]), ['images' => []], false],
            'allowed values' => [$r('unit', 'allowed_values', ['values' => ['pcs', 'box']]), ['unit' => 'kg'], false],
            'url: ftp rejected' => [$r('meta_title', 'valid_url'), ['meta_title' => 'ftp://x.test/a'], false],
            'img alt: one missing' => [$r('images', 'img_alt'), ['images' => ['Front', null]], false],
            'img alt: no images passes' => [$r('images', 'img_alt'), ['images' => []], true],
            'specs: none entered' => [$r('specifications', 'specs_filled'), ['specifications' => []], false],
            'specs: one empty row' => [$r('specifications', 'specs_filled'),
                ['specifications' => [['label' => 'DPI', 'value' => '26000'], ['label' => 'Weight', 'value' => '']]], false],
        ];
    }

    #[DataProvider('cases')]
    public function test_rule_types(array $rule, array $data, bool $passes): void
    {
        $this->assertSame($passes, (new Validator)->check($rule, $data)->passed);
    }

    public function test_failure_messages_name_the_field_and_the_numbers(): void
    {
        $v = new Validator;
        $this->assertSame('Selling price (16,500) is above Regular price (16,000)', $v->check(
            ['field' => 'selling_price', 'type' => 'not_above_field', 'params' => ['other' => 'regular_price']],
            ['selling_price' => '16500.00', 'regular_price' => '16000.00'],
        )->message);
        $this->assertSame('1 of 2 specification rows are empty (Weight)', $v->check(
            ['field' => 'specifications', 'type' => 'specs_filled'],
            ['specifications' => [['label' => 'DPI', 'value' => '1'], ['label' => 'Weight', 'value' => null]]],
        )->message);
    }

    public function test_scope_limits_a_rule_to_matching_items(): void
    {
        $v = new Validator;
        $web = ['params' => ['scope' => ['field' => 'available_in_ecommerce', 'in' => ['yes']]]];
        $this->assertTrue($v->applies($web, ['available_in_ecommerce' => 'yes']));
        $this->assertFalse($v->applies($web, ['available_in_ecommerce' => 'no']));

        $notKeyboards = ['params' => ['scope' => ['field' => 'categories', 'not_in' => ['keyboards']]]];
        $this->assertFalse($v->applies($notKeyboards, ['categories' => ['Peripherals', 'Keyboards']]), 'list fields match any value, case-insensitive');
        $this->assertTrue($v->applies($notKeyboards, ['categories' => ['Mice']]));
        $this->assertTrue($v->applies($web, []), 'a missing scope field does not exclude');
    }

    public function test_score_is_share_of_applicable_checks(): void
    {
        $this->assertSame(75.0, Scorer::score(3, 1));
        $this->assertNull(Scorer::score(0, 0));
    }
}
