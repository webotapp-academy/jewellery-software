<?php

namespace App\Modules\Rates\Support;

use App\Modules\Billing\Support\JewelleryPriceCalculator;
use App\Modules\Rates\Actions\SyncLiveRates;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Reads live Indian retail rates: the Groww city page first, then the international spot price plus
 * import duty. Every figure must be a positive number; a missing or malformed field fails that feed.
 * There are no built-in fallback prices: when both feeds fail, nothing is published.
 */
class LiveMetalRateService
{
    /**
     * Supported major Indian jewellery hubs.
     */
    public const CITIES = [
        'guwahati' => 'Guwahati',
        'mumbai' => 'Mumbai',
        'delhi' => 'Delhi',
        'kolkata' => 'Kolkata',
        'chennai' => 'Chennai',
        'bangalore' => 'Bangalore',
        'hyderabad' => 'Hyderabad',
        'ahmedabad' => 'Ahmedabad',
        'jaipur' => 'Jaipur',
        'pune' => 'Pune',
        'india' => 'All India (National Average)',
    ];

    public const DOMESTIC_GOLD_URL = 'https://groww.in/gold-rates/gold-rate-today-in-';

    public const DOMESTIC_SILVER_URL = 'https://groww.in/silver-rates/silver-rate-today-in-';

    public const SPOT_GOLD_URL = 'https://api.gold-api.com/price/XAU';

    public const SPOT_SILVER_URL = 'https://api.gold-api.com/price/XAG';

    public const FX_URL = 'https://open.er-api.com/v6/latest/USD';

    private const GRAMS_PER_TROY_OUNCE = 31.1034768;

    /** Indian import duty (BCD 15% + AIDC cess) as a landed-cost multiplier for gold. */
    private const GOLD_DUTY_MULTIPLIER = 1.168;

    /** Landed-cost multiplier for silver. */
    private const SILVER_DUTY_MULTIPLIER = 1.32;

    /**
     * Fetch live rates and publish them (see SyncLiveRates). Kept for the rates:sync console command.
     *
     * @return array{city: string, source: string, gold_24k: float, gold_22k: float, silver_999: float|null, published: array<string, float>, pending: array<string, float>}
     *
     * @throws LiveRatesUnavailable
     */
    public static function sync(?string $city = 'guwahati', ?int $branchId = null, ?int $userId = null): array
    {
        return app(SyncLiveRates::class)->handle($city, $branchId, $userId);
    }

    /**
     * Rates per gram for one city. Silver is null when no feed gave a usable silver price.
     *
     * @return array{source: string, gold_24k: float, gold_22k: float, gold_18k: float, silver_999: float|null}
     *
     * @throws LiveRatesUnavailable
     */
    public static function fetchRates(string $citySlug): array
    {
        $rates = self::fetchIndianDomesticRates($citySlug) ?? self::fetchInternationalSpotRates();

        if ($rates === null) {
            throw new LiveRatesUnavailable('The live rate feeds are unavailable or returned unusable figures, so no rates were published. Try again later or enter the rate by hand.');
        }

        return $rates;
    }

    /**
     * @return array{source: string, gold_24k: float, gold_22k: float, gold_18k: float, silver_999: float|null}|null
     */
    private static function fetchIndianDomesticRates(string $citySlug): ?array
    {
        $gold = self::nextData(self::DOMESTIC_GOLD_URL.$citySlug);
        $physical = $gold['props']['pageProps']['goldRateData']['physicalGoldRate'] ?? [];
        $prices = ($physical[$citySlug] ?? $physical['india'] ?? [])['price'] ?? [];

        $gold24 = self::positive($prices['TWENTY_FOUR'] ?? null);
        $gold22 = self::positive($prices['TWENTY_TWO'] ?? null);
        $gold18 = self::positive($prices['EIGHTEEN'] ?? null);

        if ($gold24 === null || $gold22 === null || $gold18 === null) {
            return null;
        }

        $silver = null;
        $silverData = self::nextData(self::DOMESTIC_SILVER_URL.$citySlug);

        foreach ($silverData['props']['pageProps']['cityRates'] ?? [] as $cityRate) {
            if (! is_array($cityRate)) {
                continue;
            }

            if (strtolower((string) ($cityRate['slug'] ?? '')) === $citySlug || strtolower((string) ($cityRate['city'] ?? '')) === $citySlug) {
                $silver = self::positive($cityRate['todayPrice'] ?? null);
                break;
            }
        }

        return [
            'source' => 'Indian Retail Market Feed',
            'gold_24k' => $gold24,
            'gold_22k' => $gold22,
            'gold_18k' => $gold18,
            'silver_999' => $silver,
        ];
    }

    /**
     * @return array{source: string, gold_24k: float, gold_22k: float, gold_18k: float, silver_999: float|null}|null
     */
    private static function fetchInternationalSpotRates(): ?array
    {
        $goldUsdPerOz = self::positive(self::json(self::SPOT_GOLD_URL)['price'] ?? null);
        $inrPerUsd = self::positive(self::json(self::FX_URL)['rates']['INR'] ?? null);

        if ($goldUsdPerOz === null || $inrPerUsd === null) {
            return null;
        }

        $gold24k = round($goldUsdPerOz * $inrPerUsd / self::GRAMS_PER_TROY_OUNCE * self::GOLD_DUTY_MULTIPLIER, 2);
        $silverUsdPerOz = self::positive(self::json(self::SPOT_SILVER_URL)['price'] ?? null);

        return [
            'source' => 'Spot + Indian Customs Import Duty (Landed)',
            'gold_24k' => $gold24k,
            'gold_22k' => JewelleryPriceCalculator::deriveRateFrom24K($gold24k, '22K'),
            'gold_18k' => JewelleryPriceCalculator::deriveRateFrom24K($gold24k, '18K'),
            'silver_999' => $silverUsdPerOz === null
                ? null
                : round($silverUsdPerOz * $inrPerUsd / self::GRAMS_PER_TROY_OUNCE * self::SILVER_DUTY_MULTIPLIER, 2),
        ];
    }

    /**
     * The __NEXT_DATA__ JSON embedded in a Groww page, or an empty array.
     *
     * @return array<mixed>
     */
    private static function nextData(string $url): array
    {
        try {
            $response = Http::withHeaders(['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)'])->timeout(6)->get($url);
        } catch (Throwable) {
            return [];
        }

        if (! $response->successful() || ! preg_match('/<script[^>]*id=["\']__NEXT_DATA__["\'][^>]*>(.*?)<\/script>/s', $response->body(), $matches)) {
            return [];
        }

        $data = json_decode($matches[1], true);

        return is_array($data) ? $data : [];
    }

    /**
     * @return array<mixed>
     */
    private static function json(string $url): array
    {
        try {
            $response = Http::timeout(5)->get($url);
        } catch (Throwable) {
            return [];
        }

        $data = $response->successful() ? $response->json() : null;

        return is_array($data) ? $data : [];
    }

    private static function positive(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return is_finite($number) && $number > 0 ? $number : null;
    }
}
