<?php

namespace App\Modules\Rates\Actions;

use App\Modules\Billing\Support\JewelleryPriceCalculator;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Rates\Models\MetalRate;
use App\Modules\Rates\Support\MetalPurities;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/**
 * Publishes a rate entered by hand. A user who may approve rates publishes it straight away; anyone else
 * creates it pending, with one ApprovalRequest whose payload links the auto-calculated purities.
 */
class PublishMetalRate
{
    /**
     * @param  array{branch_id?: int|string|null, metal_type: string, purity: string, rate_per_gram: float|int|string, effective_at?: string|null, auto_calculate_purities?: bool|int|string|null, notes?: string|null}  $data
     * @return array{rate: MetalRate, approved: bool}
     */
    public function handle(array $data, User $user): array
    {
        $approved = $user->canManage('rates');
        $branchId = isset($data['branch_id']) && $data['branch_id'] !== '' ? (int) $data['branch_id'] : null;
        $effectiveAt = $data['effective_at'] ?? now();
        $ratePerGram = (float) $data['rate_per_gram'];

        $rate = DB::transaction(function () use ($data, $user, $approved, $branchId, $effectiveAt, $ratePerGram): MetalRate {
            $attributes = [
                'branch_id' => $branchId,
                'effective_at' => $effectiveAt,
                'status' => $approved ? 'approved' : 'pending',
                'created_by' => $user->id,
                'approved_by' => $approved ? $user->id : null,
            ];

            $rate = MetalRate::create($attributes + [
                'metal_type' => $data['metal_type'],
                'purity' => $data['purity'],
                'rate_per_gram' => $ratePerGram,
                'notes' => $data['notes'] ?? null,
            ]);

            $derivedIds = [];

            if ($data['metal_type'] === 'Gold' && $data['purity'] === '24K' && filter_var($data['auto_calculate_purities'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                foreach (MetalPurities::DERIVED_FROM_GOLD_24K as $purity) {
                    $derivedIds[] = MetalRate::create($attributes + [
                        'derived_from_id' => $rate->id,
                        'metal_type' => 'Gold',
                        'purity' => $purity,
                        'rate_per_gram' => JewelleryPriceCalculator::deriveRateFrom24K($ratePerGram, $purity),
                        'notes' => 'Auto-calculated from 24K rate',
                    ])->id;
                }
            }

            if (! $approved) {
                ApprovalRequest::create([
                    'branch_id' => $user->branch_id,
                    'type' => 'rate_change',
                    'subject_type' => Relation::getMorphAlias(MetalRate::class),
                    'subject_id' => $rate->id,
                    'requested_by' => $user->id,
                    'reason' => "Rate update request: {$data['metal_type']} {$data['purity']} @ ₹{$ratePerGram}/g",
                    'payload' => [
                        'branch_id' => $branchId,
                        'metal_type' => $data['metal_type'],
                        'purity' => $data['purity'],
                        'rate_per_gram' => $ratePerGram,
                        'effective_at' => (string) $effectiveAt,
                        'linked_rate_ids' => $derivedIds,
                    ],
                ]);
            }

            $derivedNote = $derivedIds === [] ? '' : ' (with '.count($derivedIds).' derived purities)';
            AuditService::log('MetalRates', 'create', ($approved ? 'Published' : 'Requested')." {$data['metal_type']} {$data['purity']} rate ₹{$ratePerGram}/g{$derivedNote}", $rate);

            return $rate;
        });

        return ['rate' => $rate, 'approved' => $approved];
    }
}
