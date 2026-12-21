<?php

namespace App\Modules\Billing\Tests\Unit;

use App\Modules\Billing\Support\JewelleryPriceCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The POS and old-gold screens preview amounts in the browser with app/Modules/Billing/resources/js/price-calculator.js. Both that module
 * (tests/js/price-calculator.test.js) and the server calculator are held to the same fixture files,
 * so the amount a cashier sees is the amount that gets saved.
 */
class PriceCalculatorParityTest extends TestCase
{
    /**
     * @return iterable<string, array{array<int, array<string, mixed>>, array<string, mixed>, array<string, mixed>}>
     */
    public static function cases(): iterable
    {
        $cases = json_decode(file_get_contents(__DIR__.'/../fixtures/pos-calc-cases.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach ($cases as $case) {
            yield $case['name'] => [$case['items'], $case['options'], $case['expected']];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('cases')]
    public function test_server_calculator_matches_fixture(array $items, array $options, array $expected): void
    {
        $actual = (new JewelleryPriceCalculator)->calculateInvoice($items, $options);

        foreach ($expected['items'] ?? [] as $index => $expectedItem) {
            foreach ($expectedItem as $key => $value) {
                $this->assertEquals($value, $actual['items'][$index][$key], "items[$index].$key");
            }
        }
        unset($expected['items']);

        foreach ($expected as $key => $value) {
            $this->assertEquals($value, $actual[$key], $key);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function oldGoldCases(): iterable
    {
        $cases = json_decode(file_get_contents(__DIR__.'/../fixtures/old-gold-cases.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach ($cases as $case) {
            yield $case['name'] => [$case['input'], $case['expected']];
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('oldGoldCases')]
    public function test_old_gold_valuation_matches_fixture(array $input, array $expected): void
    {
        $actual = (new JewelleryPriceCalculator)->calculateOldGold($input);

        foreach ($expected as $key => $value) {
            $this->assertEquals($value, $actual[$key], $key);
        }
    }
}
