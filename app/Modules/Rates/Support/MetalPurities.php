<?php

namespace App\Modules\Rates\Support;

use App\Modules\Billing\Support\JewelleryPriceCalculator;

/**
 * The metal and purity pairs a rate can be published for. Every purity is a key of
 * JewelleryPriceCalculator::PURITY_FACTORS, so a published rate can always be priced.
 */
class MetalPurities
{
    /** @var array<string, list<string>> */
    public const BY_METAL = [
        'Gold' => ['24K', '22K', '20K', '18K', '14K', '9K'],
        'Silver' => ['999', '925'],
        'Platinum' => ['950'],
    ];

    /** Purities derived from a 24K gold rate when "auto-calculate" is ticked. */
    public const DERIVED_FROM_GOLD_24K = ['22K', '20K', '18K', '14K', '9K'];

    /**
     * @return list<string>
     */
    public static function metals(): array
    {
        return array_keys(self::BY_METAL);
    }

    /**
     * @return list<string> empty for an unknown metal
     */
    public static function for(?string $metalType): array
    {
        $purities = self::BY_METAL[$metalType] ?? [];

        return array_values(array_filter(
            $purities,
            fn (string $purity): bool => array_key_exists($purity, JewelleryPriceCalculator::PURITY_FACTORS),
        ));
    }
}
