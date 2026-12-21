<?php

namespace App\Modules\Crm\Support;

/**
 * Brings the ways a mobile number gets typed to one stored form, so the unique check on
 * customers.phone catches "+91 98201-12233", "098201 12233" and "9820112233" as the same number.
 *
 * Indian numbers become their 10 digits. Other international numbers keep a leading + and digits.
 */
class PhoneNumber
{
    public static function normalise(string $phone): string
    {
        $trimmed = trim($phone);
        $international = str_starts_with($trimmed, '+') || str_starts_with($trimmed, '00');
        $digits = preg_replace('/\D/', '', $trimmed) ?? '';

        if (str_starts_with($trimmed, '00')) {
            $digits = substr($digits, 2);
        }

        if ($international) {
            return str_starts_with($digits, '91') && strlen($digits) === 12 ? substr($digits, 2) : '+'.$digits;
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }

        return $digits;
    }

    /**
     * A normalised number the app accepts: 10 Indian digits, or + and 8 to 15 digits.
     */
    public static function isValid(string $normalised): bool
    {
        return preg_match('/^(\d{10}|\+\d{8,15})$/', $normalised) === 1;
    }
}
