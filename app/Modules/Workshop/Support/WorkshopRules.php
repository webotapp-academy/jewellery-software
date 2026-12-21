<?php

namespace App\Modules\Workshop\Support;

use App\Modules\Billing\Support\JewelleryPriceCalculator;
use App\Modules\Inventory\Support\MetalPurities;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Validation rules shared by the manufacturing, custom-order and repair forms.
 */
class WorkshopRules
{
    /** @var list<string> */
    public const METALS = ['Gold', 'Silver', 'Platinum'];

    /** Largest weight in grams the decimal(10,3) weight columns hold comfortably. */
    public const MAX_WEIGHT = 999999;

    /** Largest rupee amount accepted for a charge, rate or advance. */
    public const MAX_AMOUNT = 999999999;

    /**
     * @return list<string>
     */
    public static function purities(): array
    {
        return array_map('strval', array_keys(JewelleryPriceCalculator::PURITY_FACTORS));
    }

    public static function activeBranch(): Exists
    {
        return Rule::exists('branches', 'id')->where('is_active', true);
    }

    /** Work can only be assigned to an active staff member whose role is artisan. */
    public static function activeArtisan(): Exists
    {
        return Rule::exists('users', 'id')->where('role', 'artisan')->where('is_active', true);
    }

    /**
     * Metal and purity fields. The purity must also be one the chosen metal is sold in, using the
     * same pairs Inventory accepts for products (MetalPurities), so Silver 22K or Gold 925 is refused.
     *
     * @param  string  $metal  the submitted metal_type
     * @return array<string, list<mixed>>
     */
    public static function metalAndPurity(string $metal): array
    {
        return [
            'metal_type' => ['required', 'string', Rule::in(self::METALS)],
            'purity' => ['bail', 'required', 'string', Rule::in(self::purities()), self::soldIn($metal)],
        ];
    }

    /**
     * Fails a purity the given metal is not sold in. An unknown metal is left to the metal_type rule.
     */
    private static function soldIn(string $metal): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($metal): void {
            if (in_array($metal, MetalPurities::metals(), true) && ! MetalPurities::isValidPair($metal, (string) $value)) {
                $fail("{$metal} is not sold in {$value}. Choose one of: ".implode(', ', MetalPurities::puritiesFor($metal)).'.');
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'branch_id.exists' => 'Choose an active branch.',
            'artisan_id.exists' => 'Choose an active staff member with the artisan role.',
            'metal_type.in' => 'Choose Gold, Silver or Platinum.',
            'purity.in' => 'Choose a purity from the list ('.implode(', ', self::purities()).').',
        ];
    }
}
