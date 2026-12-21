<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Billing\Models\InvoicePayment;
use App\Modules\Billing\Support\InvoicePricer;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Crm\Models\Customer;
use App\Modules\Crm\Models\LoyaltyTransaction;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves a POS bill: prices it on the server, sells the pieces, records the payment and the customer's
 * balance and loyalty, and links the old-gold receipt so it can't be deducted again.
 *
 * Estimates are priced and saved but sell nothing, take no payment and touch no balances.
 */
class CheckoutInvoice
{
    /** One loyalty point per this many rupees billed. */
    public const RUPEES_PER_POINT = 500;

    public function __construct(private InvoicePricer $pricer) {}

    /**
     * @param  array<string, mixed>  $data  validated CheckoutRequest data
     * @return array{invoice: Invoice, change: float}
     *
     * @throws ValidationException
     */
    public function handle(array $data, User $cashier): array
    {
        return DB::transaction(function () use ($data, $cashier): array {
            $isEstimate = ($data['invoice_type'] ?? 'sale') === 'estimate';
            $priced = $this->pricer->price($data, lock: true);
            $totals = $priced['totals'];
            $grandTotal = (float) $totals['grand_total'];

            [$paidAmount, $change] = $isEstimate ? [0.0, 0.0] : $this->settle($data, $grandTotal);
            $balanceDue = $isEstimate ? 0.0 : max(0, round($grandTotal - $paidAmount, 2));
            $status = match (true) {
                $isEstimate => 'estimate',
                $balanceDue <= 0 => 'paid',
                $paidAmount > 0 => 'partial',
                default => 'credit',
            };

            $invoice = UniqueCode::create(fn (int $attempt): Invoice => Invoice::create([
                'invoice_no' => 'INV-'.date('Y').'-'.str_pad((string) ((Invoice::max('id') ?? 0) + 1 + $attempt), 4, '0', STR_PAD_LEFT),
                'branch_id' => $data['branch_id'],
                'customer_id' => $data['customer_id'] ?? null,
                'salesperson_id' => $data['salesperson_id'] ?? $cashier->id,
                'cashier_id' => $cashier->id,
                'invoice_type' => $data['invoice_type'] ?? 'sale',
                'gst_type' => $data['gst_type'] ?? 'intra',
                'subtotal' => $totals['subtotal'],
                'making_total' => $totals['making_total'],
                'stone_total' => $totals['stone_total'],
                'discount_amount' => $totals['discount_amount'],
                'cgst_amount' => $totals['cgst_amount'],
                'sgst_amount' => $totals['sgst_amount'],
                'igst_amount' => $totals['igst_amount'],
                'round_off' => $totals['round_off'],
                'old_gold_deduction' => $totals['old_gold_deduction'],
                'advance_adjusted' => $totals['advance_adjusted'],
                'scheme_adjusted' => $totals['scheme_adjusted'],
                'grand_total' => $grandTotal,
                'paid_amount' => $paidAmount,
                'balance_due' => $balanceDue,
                'status' => $status,
                'notes' => $data['notes'] ?? null,
                'billed_at' => now(),
            ]));

            $this->saveLines($invoice, $priced['lines'], $totals['items'], $isEstimate, $cashier);

            if (! $isEstimate) {
                $this->recordPayment($invoice, $data, $paidAmount, $cashier);
                $priced['oldGold']?->update(['invoice_id' => $invoice->id]);
                $this->creditCustomer($invoice, $balanceDue, $grandTotal);
            }

            AuditService::log('POS', 'create_invoice', "Generated {$invoice->invoice_type} {$invoice->invoice_no} for ".CurrencyFormatter::inr($grandTotal, 2), $invoice, array_filter([
                'old_gold_receipt' => $priced['oldGold']?->receipt_no,
                'change_returned' => $change > 0 ? $change : null,
            ]));

            return ['invoice' => $invoice, 'change' => $change];
        });
    }

    /**
     * Cash handed over above the bill is change: the invoice records the bill amount as paid. Card, UPI
     * and bank payments are exact, so more than the bill is a typing mistake.
     *
     * @param  array<string, mixed>  $data
     * @return array{float, float} paid amount to record, change to return
     *
     * @throws ValidationException
     */
    private function settle(array $data, float $grandTotal): array
    {
        $tendered = round((float) $data['paid_amount'], 2);

        if ($tendered <= $grandTotal) {
            return [$tendered, 0.0];
        }

        if ($data['payment_method'] !== 'cash') {
            throw ValidationException::withMessages([
                'paid_amount' => 'Paid amount can\'t be more than the bill total of '.CurrencyFormatter::inr($grandTotal, 2).' for '.str_replace('_', ' ', $data['payment_method']).' payments.',
            ]);
        }

        return [$grandTotal, round($tendered - $grandTotal, 2)];
    }

    /**
     * @param  list<array<string, mixed>>  $lines  pricer input lines
     * @param  list<array<string, mixed>>  $calculated  calculator output, same order
     */
    private function saveLines(Invoice $invoice, array $lines, array $calculated, bool $isEstimate, User $cashier): void
    {
        foreach ($lines as $index => $line) {
            $amounts = $calculated[$index];

            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'inventory_item_id' => $line['inventory_item_id'],
                'product_name' => $line['product_name'],
                'metal_type' => $line['metal_type'],
                'purity' => $line['purity'],
            ] + array_intersect_key($amounts, array_flip([
                'gross_weight', 'stone_weight', 'net_weight', 'metal_rate', 'metal_value', 'wastage_pct',
                'wastage_weight', 'wastage_value', 'making_charge_type', 'making_charge_rate',
                'making_charge_amount', 'stone_charge', 'diamond_charge', 'hallmark_charge', 'other_charge',
                'discount', 'taxable_value', 'gst_rate', 'gst_amount', 'line_total',
            ])));

            if ($isEstimate || $line['inventory_item_id'] === null) {
                continue;
            }

            InventoryItem::whereKey($line['inventory_item_id'])->update(['status' => 'sold']);
            StockMovement::create([
                'inventory_item_id' => $line['inventory_item_id'],
                'branch_id' => $invoice->branch_id,
                'type' => 'sale',
                'reference' => $invoice->invoice_no,
                'notes' => "Sold via POS {$invoice->invoice_no}",
                'user_id' => $cashier->id,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordPayment(Invoice $invoice, array $data, float $paidAmount, User $cashier): void
    {
        if ($paidAmount <= 0) {
            return;
        }

        InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'method' => $data['payment_method'],
            'amount' => $paidAmount,
            'reference_no' => $data['payment_reference'] ?? null,
            'paid_at' => now(),
            'received_by' => $cashier->id,
        ]);
    }

    private function creditCustomer(Invoice $invoice, float $balanceDue, float $grandTotal): void
    {
        if ($invoice->customer_id === null) {
            return;
        }

        $customer = Customer::lockForUpdate()->find($invoice->customer_id);

        if ($balanceDue > 0) {
            $customer->increment('outstanding_balance', $balanceDue);
        }

        $earnedPoints = (int) floor($grandTotal / self::RUPEES_PER_POINT);

        if ($earnedPoints > 0) {
            $customer->increment('loyalty_points', $earnedPoints);
            LoyaltyTransaction::create([
                'customer_id' => $customer->id,
                'points' => $earnedPoints,
                'type' => 'earn',
                'reference' => $invoice->invoice_no,
                'description' => "Earned on invoice {$invoice->invoice_no}",
            ]);
        }
    }
}
