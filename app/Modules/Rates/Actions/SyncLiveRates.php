<?php

namespace App\Modules\Rates\Actions;

use App\Modules\Billing\Support\JewelleryPriceCalculator;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Rates\Models\MetalRate;
use App\Modules\Rates\Support\LiveMetalRateService;
use App\Modules\Rates\Support\LiveRatesUnavailable;
use App\Modules\Rates\Support\MetalPurities;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Publishes live market rates in one transaction. A fetched rate more than 10% away from the approved
 * rate in effect is saved as pending instead, and all such rates from one sync share a single
 * ApprovalRequest (subject = the first, the rest in payload.linked_rate_ids). Purities derived from a
 * held-back 24K rate are held back with it. Silver is skipped, never guessed, when no feed priced it.
 */
class SyncLiveRates
{
    /** Largest move (as a fraction of the rate in effect) published without a second look. */
    public const MAX_AUTO_PUBLISH_MOVE = 0.10;

    /**
     * @return array{city: string, source: string, gold_24k: float, gold_22k: float, silver_999: float|null, published: array<string, float>, pending: array<string, float>}
     *
     * @throws LiveRatesUnavailable when no feed returned usable rates (nothing is published)
     * @throws InvalidArgumentException for an unknown branch
     */
    public function handle(?string $city, ?int $branchId = null, ?int $userId = null): array
    {
        $citySlug = strtolower(trim($city ?: (string) Setting::get('default_rate_city', 'guwahati')));

        if (! array_key_exists($citySlug, LiveMetalRateService::CITIES)) {
            $citySlug = 'guwahati';
        }

        if ($branchId !== null && ! Branch::whereKey($branchId)->exists()) {
            throw new InvalidArgumentException("Branch #{$branchId} does not exist.");
        }

        $cityName = LiveMetalRateService::CITIES[$citySlug];
        $fetched = LiveMetalRateService::fetchRates($citySlug);
        $entries = $this->entries($fetched, $cityName, $branchId);

        $published = [];
        $pending = [];

        DB::transaction(function () use ($entries, $branchId, $userId, $cityName, $fetched, &$published, &$pending): void {
            $now = now();
            $pendingRates = [];

            foreach ($entries as $entry) {
                $rate = MetalRate::create([
                    'branch_id' => $branchId,
                    'metal_type' => $entry['metal_type'],
                    'purity' => $entry['purity'],
                    'rate_per_gram' => $entry['rate'],
                    'effective_at' => $now,
                    'status' => $entry['hold'] ? 'pending' : 'approved',
                    'created_by' => $userId,
                    'approved_by' => $entry['hold'] ? null : $userId,
                    'notes' => $entry['notes'],
                ]);

                $label = "{$entry['metal_type']} {$entry['purity']}";

                if ($entry['hold']) {
                    $pendingRates[] = $rate;
                    $pending[$label] = $entry['rate'];
                } else {
                    $published[$label] = $entry['rate'];
                }
            }

            if ($pendingRates !== []) {
                $this->requestApproval($pendingRates, $entries, $branchId, $userId, $cityName);
            }

            $silver = $fetched['silver_999'] === null ? 'silver skipped (no usable price)' : "Silver ₹{$fetched['silver_999']}/g";
            $heldBack = $pending === [] ? '' : '; held for approval: '.implode(', ', array_keys($pending));

            AuditService::log('MetalRates', 'sync_api', "Live rates synced for {$cityName} ({$fetched['source']}): 24K ₹{$fetched['gold_24k']}/g, 22K ₹{$fetched['gold_22k']}/g, {$silver}{$heldBack}");
        });

        return [
            'city' => $cityName,
            'source' => $fetched['source'],
            'gold_24k' => $fetched['gold_24k'],
            'gold_22k' => $fetched['gold_22k'],
            'silver_999' => $fetched['silver_999'],
            'published' => $published,
            'pending' => $pending,
        ];
    }

    /**
     * The rates to write, each marked hold when it moved too far from the rate in effect. Baselines are
     * read before anything is written.
     *
     * @param  array{source: string, gold_24k: float, gold_22k: float, gold_18k: float, silver_999: float|null}  $fetched
     * @return list<array{metal_type: string, purity: string, rate: float, notes: string, hold: bool, baseline: float}>
     */
    private function entries(array $fetched, string $cityName, ?int $branchId): array
    {
        $source = $fetched['source'];
        $rows = [
            ['Gold', '24K', $fetched['gold_24k'], "Live Rate: {$cityName} ({$source})"],
            ['Gold', '22K', $fetched['gold_22k'], "Live Rate: {$cityName} 916 Hallmark ({$source})"],
            ['Gold', '18K', $fetched['gold_18k'], "Live Rate: {$cityName} 18K ({$source})"],
        ];

        foreach (array_diff(MetalPurities::DERIVED_FROM_GOLD_24K, ['22K', '18K']) as $purity) {
            $rows[] = ['Gold', $purity, JewelleryPriceCalculator::deriveRateFrom24K($fetched['gold_24k'], $purity), "Derived from {$cityName} 24K rate"];
        }

        if ($fetched['silver_999'] !== null) {
            $rows[] = ['Silver', '999', $fetched['silver_999'], "Live Silver: {$cityName} ({$source})"];
        }

        $entries = [];
        $hold24k = false;

        foreach ($rows as [$metal, $purity, $rate, $notes]) {
            $baseline = MetalRate::latestRate($metal, $purity, $branchId);
            $hold = $baseline > 0 && abs($rate - $baseline) > $baseline * self::MAX_AUTO_PUBLISH_MOVE;

            if ($metal === 'Gold' && $purity === '24K') {
                $hold24k = $hold;
            } elseif ($metal === 'Gold' && ! in_array($purity, ['22K', '18K'], true)) {
                $hold = $hold || $hold24k;
            }

            $entries[] = ['metal_type' => $metal, 'purity' => $purity, 'rate' => (float) $rate, 'notes' => $notes, 'hold' => $hold, 'baseline' => $baseline];
        }

        return $entries;
    }

    /**
     * @param  list<MetalRate>  $pendingRates
     * @param  list<array{metal_type: string, purity: string, rate: float, notes: string, hold: bool, baseline: float}>  $entries
     */
    private function requestApproval(array $pendingRates, array $entries, ?int $branchId, ?int $userId, string $cityName): void
    {
        $requesterId = $userId
            ?? User::where('role', 'admin')->where('is_active', true)->orderBy('id')->value('id')
            ?? User::orderBy('id')->value('id');

        if ($requesterId === null) {
            throw new LiveRatesUnavailable('Some live rates moved more than 10% and need approval, but there is no user to raise the request. Nothing was published.');
        }

        $subject = $pendingRates[0];
        $moves = collect($entries)
            ->filter(fn (array $entry): bool => $entry['hold'])
            ->map(fn (array $entry): string => "{$entry['metal_type']} {$entry['purity']} ₹{$entry['baseline']} → ₹{$entry['rate']}")
            ->implode(', ');

        ApprovalRequest::create([
            'branch_id' => $branchId ?? User::whereKey($requesterId)->value('branch_id'),
            'type' => 'rate_change',
            'subject_type' => Relation::getMorphAlias(MetalRate::class),
            'subject_id' => $subject->id,
            'requested_by' => $requesterId,
            'reason' => "Live rate sync for {$cityName} moved more than ".(int) (self::MAX_AUTO_PUBLISH_MOVE * 100)."% from the approved rate: {$moves}",
            'payload' => [
                'source' => 'live_sync',
                'city' => $cityName,
                'branch_id' => $branchId,
                'linked_rate_ids' => array_map(fn (MetalRate $rate): int => $rate->id, array_slice($pendingRates, 1)),
                'raised_by_system' => $userId === null,
            ],
        ]);
    }
}
