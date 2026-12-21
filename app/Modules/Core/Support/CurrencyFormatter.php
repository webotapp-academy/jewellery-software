<?php

namespace App\Modules\Core\Support;

class CurrencyFormatter
{
    /**
     * Format an amount as Indian rupees with lakh/crore grouping: ₹12,34,567.00.
     *
     * Done by hand rather than with NumberFormatter so output does not depend on the intl extension.
     */
    public static function inr(float|int|string|null $amount, int $decimals = 0): string
    {
        $amount = (float) $amount;
        $formatted = number_format(abs($amount), $decimals, '.', '');
        [$whole, $fraction] = array_pad(explode('.', $formatted), 2, null);

        if (strlen($whole) > 3) {
            $whole = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($whole, 0, -3)).','.substr($whole, -3);
        }

        $sign = $amount < 0 && (float) $formatted > 0 ? '-' : '';

        return $sign.'₹'.$whole.($fraction === null ? '' : '.'.$fraction);
    }
}
