<?php

namespace App\Modules\OldGold\Actions;

use App\Modules\Billing\Support\JewelleryPriceCalculator;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\OldGold\Models\OldGoldPurchase;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Values and registers old gold bought or taken in exchange. The valuation uses the fine-gold weight
 * (purity already applied) times a 24K rate, so the default rate is today's approved 24K rate for the
 * branch. A user who may approve POS approves the receipt on the spot; anyone else creates a pending
 * receipt with an ApprovalRequest.
 */
class RegisterOldGoldPurchase
{
    /** How far a typed 24K rate may stray from the approved rate (0.20 = 20%). */
    public const RATE_TOLERANCE = 0.20;

    public function __construct(private JewelleryPriceCalculator $calculator) {}

    /**
     * @param  array{branch_id: int|string, customer_id?: int|string|null, item_description: string, gross_weight: float|int|string, stone_weight?: float|int|string|null, tested_purity: string, purity_pct: float|int|string, applied_rate?: float|int|string|null, deduction_pct?: float|int|string|null, melting_loss_pct?: float|int|string|null, settlement_type: string}  $data
     *
     * @throws ValidationException (key "applied_rate") when no rate is approved or the typed rate is out of range
     */
    public function handle(array $data, User $user): OldGoldPurchase
    {
        $data['applied_rate'] = $this->appliedRate($data);
        $calc = $this->calculator->calculateOldGold(array_filter($data, fn ($value): bool => $value !== null));
        $approvedNow = $user->canManage('pos');

        return DB::transaction(function () use ($data, $calc, $approvedNow, $user): OldGoldPurchase {
            $record = UniqueCode::create(fn (): OldGoldPurchase => OldGoldPurchase::create([
                'receipt_no' => 'OGP-'.strtoupper(Str::random(6)),
                'branch_id' => $data['branch_id'],
                'customer_id' => $data['customer_id'] ?? null,
                'item_description' => $data['item_description'],
                'gross_weight' => $calc['gross_weight'],
                'stone_weight' => $calc['stone_weight'],
                'net_weight' => $calc['net_weight'],
                'tested_purity' => $data['tested_purity'],
                'purity_pct' => $calc['purity_pct'],
                'fine_gold_weight' => $calc['fine_gold_weight'],
                'applied_rate' => $calc['applied_rate'],
                'deduction_pct' => $calc['deduction_pct'],
                'melting_loss_pct' => $calc['melting_loss_pct'],
                'valuation_amount' => $calc['valuation_amount'],
                'settlement_type' => $data['settlement_type'],
                'customer_declaration' => true,
                'status' => $approvedNow ? 'approved' : 'pending_approval',
                'approved_by' => $approvedNow ? $user->id : null,
            ]));

            if (! $approvedNow) {
                ApprovalRequest::create([
                    'branch_id' => $record->branch_id,
                    'type' => 'old_gold_purchase',
                    'subject_type' => Relation::getMorphAlias(OldGoldPurchase::class),
                    'subject_id' => $record->id,
                    'requested_by' => $user->id,
                    'status' => 'pending',
                    'reason' => "Old gold receipt {$record->receipt_no}: {$record->item_description}, valued ".CurrencyFormatter::inr($record->valuation_amount, 2),
                    'payload' => [
                        'receipt_no' => $record->receipt_no,
                        'net_weight' => (float) $record->net_weight,
                        'fine_gold_weight' => (float) $record->fine_gold_weight,
                        'applied_rate' => (float) $record->applied_rate,
                        'valuation_amount' => (float) $record->valuation_amount,
                        'settlement_type' => $record->settlement_type,
                    ],
                ]);
            }

            AuditService::log('OldGold', 'create', "Registered old gold purchase {$record->receipt_no} (".CurrencyFormatter::inr($record->valuation_amount, 2).", {$record->status})", $record);

            return $record;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function appliedRate(array $data): float
    {
        $approvedRate = MetalRate::latestRate('Gold', '24K', (int) $data['branch_id']);

        if ($approvedRate <= 0) {
            throw ValidationException::withMessages([
                'applied_rate' => 'No approved 24K gold rate is set. Publish today\'s rate before valuing old gold.',
            ]);
        }

        if (! isset($data['applied_rate'])) {
            return $approvedRate;
        }

        $typed = (float) $data['applied_rate'];
        $lowest = round($approvedRate * (1 - self::RATE_TOLERANCE), 2);
        $highest = round($approvedRate * (1 + self::RATE_TOLERANCE), 2);

        if ($typed < $lowest || $typed > $highest) {
            throw ValidationException::withMessages([
                'applied_rate' => 'The 24K rate must be within '.(self::RATE_TOLERANCE * 100).'% of today\'s approved rate of '.CurrencyFormatter::inr($approvedRate, 2).' ('.CurrencyFormatter::inr($lowest, 2).' to '.CurrencyFormatter::inr($highest, 2).').',
            ]);
        }

        return $typed;
    }
}
