<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Billing\Support\JewelleryPriceCalculator;

/**
 * Metals the showroom stocks and the purities each one is sold in. Every purity is a key of
 * JewelleryPriceCalculator::PURITY_FACTORS, so a product can always be priced from a rate.
 */
class MetalPurities
{
    /** @var array<string, list<string>> */
    public const BY_METAL = [
        'Gold' => ['24K', '22K', '20K', '18K', '14K', '9K'],
        'Silver' => ['999', '925'],
        'Platinum' => ['950'],
    ];

    /**
     * @return list<string>
     */
    public static function metals(): array
    {
        return array_keys(self::BY_METAL);
    }

    /**
     * Purities known to the price calculator, in its order.
     *
     * @return list<string>
     */
    public static function purities(): array
    {
        return array_keys(JewelleryPriceCalculator::PURITY_FACTORS);
    }

    /**
     * @return list<string>
     */
    public static function puritiesFor(string $metal): array
    {
        return array_values(array_intersect(self::BY_METAL[$metal] ?? [], self::purities()));
    }

    public static function isValidPair(string $metal, string $purity): bool
    {
        return in_array($purity, self::puritiesFor($metal), true);
    }
}
