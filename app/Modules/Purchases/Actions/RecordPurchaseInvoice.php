<?php

namespace App\Modules\Purchases\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Purchases\Models\PurchaseInvoice;
use App\Modules\Purchases\Models\SupplierPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecordPurchaseInvoice
{
    /**
     * Records a supplier bill and, when something was paid at once, the matching supplier payment,
     * in one transaction so the bill's paid amount always equals its payments.
     *
     * @param  array{supplier_id: int|string, branch_id: int|string, bill_date: string, metal_type: string, purity: string, metal_weight: float|string, stone_amount?: float|string|null, making_amount?: float|string|null, gst_amount?: float|string|null, total_amount: float|string, paid_amount?: float|string|null, payment_method?: ?string, payment_reference?: ?string}  $data
     */
    public function handle(array $data): PurchaseInvoice
    {
        $total = round((float) $data['total_amount'], 2);
        $paid = round((float) ($data['paid_amount'] ?? 0), 2);

        return DB::transaction(function () use ($data, $total, $paid): PurchaseInvoice {
            $invoice = UniqueCode::create(fn (): PurchaseInvoice => PurchaseInvoice::create([
                'bill_no' => 'PUR-'.strtoupper(Str::random(6)),
                'supplier_id' => $data['supplier_id'],
                'branch_id' => $data['branch_id'],
                'bill_date' => $data['bill_date'],
                'metal_type' => $data['metal_type'],
                'purity' => $data['purity'],
                'metal_weight' => $data['metal_weight'],
                'stone_amount' => $data['stone_amount'] ?? 0,
                'making_amount' => $data['making_amount'] ?? 0,
                'gst_amount' => $data['gst_amount'] ?? 0,
                'total_amount' => $total,
                'paid_amount' => $paid,
                'status' => PurchaseInvoice::statusFor($paid, $total),
            ]));

            if ($paid > 0) {
                SupplierPayment::create([
                    'supplier_id' => $invoice->supplier_id,
                    'purchase_invoice_id' => $invoice->id,
                    'amount' => $paid,
                    'method' => $data['payment_method'] ?? 'bank_transfer',
                    'reference_no' => $data['payment_reference'] ?? null,
                    'payment_date' => $data['bill_date'],
                ]);
            }

            AuditService::log('Purchases', 'create', "Recorded purchase bill {$invoice->bill_no} for ".CurrencyFormatter::inr($total, 2).', paid '.CurrencyFormatter::inr($paid, 2), $invoice);

            return $invoice;
        });
    }
}
