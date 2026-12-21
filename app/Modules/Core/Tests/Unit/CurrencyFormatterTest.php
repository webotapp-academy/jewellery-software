<?php

namespace App\Modules\Core\Tests\Unit;

use App\Modules\Core\Support\CurrencyFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CurrencyFormatterTest extends TestCase
{
    /**
     * @return array<string, array{mixed, int, string}>
     */
    public static function amounts(): array
    {
        return [
            'zero' => [0, 0, '₹0'],
            'null' => [null, 2, '₹0.00'],
            'below a thousand' => [999, 0, '₹999'],
            'thousand' => [1000, 0, '₹1,000'],
            'lakh' => [123456.7, 2, '₹1,23,456.70'],
            'crore' => [12345678.9, 2, '₹1,23,45,678.90'],
            'ten crore' => [987654321, 0, '₹98,76,54,321'],
            'rounds to decimals' => [1999.999, 2, '₹2,000.00'],
            'numeric string from the database' => ['118450.00', 2, '₹1,18,450.00'],
            'negative' => [-250000, 0, '-₹2,50,000'],
            'negative that rounds to zero' => [-0.004, 2, '₹0.00'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_formats_with_indian_digit_grouping(mixed $amount, int $decimals, string $expected): void
    {
        $this->assertSame($expected, CurrencyFormatter::inr($amount, $decimals));
    }
}
