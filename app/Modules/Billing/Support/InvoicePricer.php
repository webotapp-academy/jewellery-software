<?php

namespace App\Modules\Billing\Support;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\OldGold\Models\OldGoldPurchase;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Prices a POS bill the way it will be invoiced. Shared by /pos/calculate and checkout so the preview
 * total is always the saved total.
 *
 * Stock lines (inventory_item_id set) are priced from the piece and its product: weights and charges
 * from the piece, metal rate from the approved rate for the billing branch, making charge, wastage and
 * GST from the product. Only the cashier's line discount is taken from the request. Custom lines keep
 * the typed values. An old-gold receipt deducts its own valuation.
 */
class InvoicePricer
{
    /** @var array<string, float> */
    private array $rates = [];

    public function __construct(private JewelleryPriceCalculator $calculator) {}

    /**
     * @param  array{
     *     branch_id: int|string,
     *     customer_id?: int|string|null,
     *     items: list<array<string, mixed>>,
     *     old_gold_purchase_id?: int|string|null,
     *     discount_amount?: float|int|string|null,
     *     gst_type?: string|null,
     *     rounding_mode?: string|null,
     *     advance_adjusted?: float|int|string|null,
     *     scheme_adjusted?: float|int|string|null,
     * }  $data  validated request data
     * @param  bool  $lock  take row locks on the pieces and the old-gold receipt (checkout only)
     * @return array{lines: list<array<string, mixed>>, totals: array<string, mixed>, pieces: Collection<int, InventoryItem>, oldGold: OldGoldPurchase|null}
     *
     * @throws ValidationException when a piece, rate, receipt or adjustment can't be billed
     */
    public function price(array $data, bool $lock = false): array
    {
        $branchId = (int) $data['branch_id'];
        $pieces = $this->loadPieces($data['items'], $lock);
        $errors = [];
        $lines = [];
        $seen = [];

        foreach (array_values($data['items']) as $index => $input) {
            $pieceId = isset($input['inventory_item_id']) ? (int) $input['inventory_item_id'] : null;

            if ($pieceId === null) {
                $lines[] = $this->customLine($input);

                continue;
            }

            $piece = $pieces->get($pieceId);
            $field = "items.{$index}.inventory_item_id";

            if ($piece === null) {
                $errors[$field] = 'This stock piece no longer exists.';

                continue;
            }

            if (isset($seen[$pieceId])) {
                $errors[$field] = "{$piece->item_code} is on this bill twice.";

                continue;
            }

            $seen[$pieceId] = true;

            if ($piece->status !== 'available') {
                $errors[$field] = "{$piece->item_code} is ".str_replace('_', ' ', $piece->status).', not available for sale.';

                continue;
            }

            if ((int) $piece->branch_id !== $branchId) {
                $errors[$field] = "{$piece->item_code} is stocked at ".(Branch::find($piece->branch_id)?->name ?? 'another branch').', not at the billing branch.';

                continue;
            }

            $line = $this->stockLine($piece, $branchId);

            if ($line['metal_rate'] <= 0) {
                $errors[$field] = "No approved {$line['metal_type']} {$line['purity']} rate is set. Publish today's rate before billing {$piece->item_code}.";

                continue;
            }

            $line['discount'] = (float) ($input['discount'] ?? 0);
            $lines[] = $line;
        }

        $oldGold = $this->resolveOldGold($data, $lock, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $totals = $this->calculator->calculateInvoice($lines, [
            'discount_amount' => $data['discount_amount'] ?? 0,
            'gst_type' => $data['gst_type'] ?? 'intra',
            'rounding_mode' => $data['rounding_mode'] ?? 'nearest_rupee',
            'old_gold_deduction' => $oldGold?->valuation_amount ?? 0,
            'advance_adjusted' => $data['advance_adjusted'] ?? 0,
            'scheme_adjusted' => $data['scheme_adjusted'] ?? 0,
        ]);

        $this->ensureAdjustmentsFit($totals);

        return ['lines' => $lines, 'totals' => $totals, 'pieces' => $pieces, 'oldGold' => $oldGold];
    }

    /**
     * Calculator input for a stock piece, priced for the given branch. Also feeds the POS catalog, so the
     * browser preview starts from the same figures checkout uses.
     *
     * @return array<string, mixed>
     */
    public function stockLine(InventoryItem $piece, int $branchId): array
    {
        $product = $piece->product;
        $metal = $product->metal_type ?? 'Gold';

        return [
            'inventory_item_id' => $piece->id,
            'product_name' => $product->name ?? $piece->item_code,
            'metal_type' => $metal,
            'purity' => $piece->purity,
            'gross_weight' => (float) $piece->gross_weight,
            'stone_weight' => (float) $piece->stone_weight,
            'net_weight' => (float) $piece->net_weight,
            'metal_rate' => $this->rateFor($metal, $piece->purity, $branchId),
            'making_charge_type' => $product->making_charge_type ?? 'per_gram',
            'making_charge_rate' => (float) ($product->making_charge_value ?? 0),
            'wastage_pct' => (float) ($product->wastage_pct ?? 0),
            'stone_charge' => (float) $piece->stone_charge,
            'diamond_charge' => (float) $piece->diamond_charge,
            'hallmark_charge' => (float) $piece->hallmark_charge,
            'other_charge' => (float) $piece->other_charge,
            'discount' => 0.0,
            'gst_rate' => (float) ($product->gst_rate ?? 3.0),
        ];
    }

    /**
     * Approved rate, looked up once per metal, purity and branch for this pricing run.
     */
    public function rateFor(string $metal, string $purity, int $branchId): float
    {
        return $this->rates["{$metal}|{$purity}|{$branchId}"] ??= MetalRate::latestRate($metal, $purity, $branchId);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function customLine(array $input): array
    {
        return [
            'inventory_item_id' => null,
            'product_name' => $input['product_name'] ?? 'Jewellery Item',
            'metal_type' => $input['metal_type'] ?? 'Gold',
            'purity' => $input['purity'] ?? '22K',
        ] + array_intersect_key($input, array_flip([
            'gross_weight', 'stone_weight', 'net_weight', 'metal_rate', 'making_charge_type',
            'making_charge_rate', 'wastage_pct', 'stone_charge', 'diamond_charge', 'hallmark_charge',
            'other_charge', 'discount', 'gst_rate',
        ]));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return Collection<int, InventoryItem>
     */
    private function loadPieces(array $items, bool $lock): Collection
    {
        $ids = collect($items)->pluck('inventory_item_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values();

        if ($ids->isEmpty()) {
            return new Collection;
        }

        return InventoryItem::with('product')
            ->whereIn('id', $ids)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()
            ->keyBy('id');
    }

    /**
     * A receipt can be deducted once, only when approved, only for gold taken in exchange (cash and bank
     * settlements were already paid out), and only on a bill for the same customer. A walk-in receipt
     * (no customer) can only be used on a walk-in bill. Sending the gold to the refinery doesn't change
     * the credit owed, so a refinery-transferred receipt that no bill uses can still be deducted.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $errors
     */
    private function resolveOldGold(array $data, bool $lock, array &$errors): ?OldGoldPurchase
    {
        if (empty($data['old_gold_purchase_id'])) {
            return null;
        }

        $receipt = OldGoldPurchase::query()
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->find((int) $data['old_gold_purchase_id']);

        $customerId = empty($data['customer_id']) ? null : (int) $data['customer_id'];
        $error = match (true) {
            $receipt === null => 'This old gold receipt no longer exists.',
            $receipt->invoice_id !== null => "Old gold receipt {$receipt->receipt_no} was already adjusted on another invoice.",
            ! in_array($receipt->status, ['approved', 'refinery_transferred'], true) => "Old gold receipt {$receipt->receipt_no} is ".str_replace('_', ' ', $receipt->status).'. Only approved receipts can be adjusted.',
            $receipt->settlement_type !== 'exchange' => "Old gold receipt {$receipt->receipt_no} was settled in {$receipt->settlement_type}, so it can't also be adjusted against a bill.",
            ($receipt->customer_id === null ? null : (int) $receipt->customer_id) !== $customerId => "Old gold receipt {$receipt->receipt_no} belongs to ".($receipt->customer_id === null ? 'a walk-in customer' : 'another customer').'. Pick the same customer on the bill.',
            default => null,
        };

        if ($error !== null) {
            $errors['old_gold_purchase_id'] = $error;

            return null;
        }

        return $receipt;
    }

    /**
     * Deductions larger than the bill would be silently dropped by the calculator's clamp at zero, losing
     * the customer's money. Refuse instead.
     *
     * @param  array<string, mixed>  $totals
     *
     * @throws ValidationException
     */
    private function ensureAdjustmentsFit(array $totals): void
    {
        $bill = round(max(0, $totals['subtotal'] - $totals['discount_amount']) + $totals['cgst_amount'] + $totals['sgst_amount'] + $totals['igst_amount'] + $totals['round_off'], 2);
        $adjustments = round($totals['old_gold_deduction'] + $totals['advance_adjusted'] + $totals['scheme_adjusted'], 2);

        if ($adjustments > $bill) {
            throw ValidationException::withMessages([
                'adjustments' => 'Old gold, advance and scheme adjustments ('.CurrencyFormatter::inr($adjustments, 2).') are more than the bill ('.CurrencyFormatter::inr($bill, 2).'). Reduce them or add items.',
            ]);
        }
    }
}
