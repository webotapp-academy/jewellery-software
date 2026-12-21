<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Core\Support\UniqueCode;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Records a sales return against a sale. A user who may approve (manage) POS approves it on the spot;
 * anyone else creates a pending return with an ApprovalRequest for a manager.
 */
class CreateSalesReturn
{
    public function __construct(private DecideSalesReturn $decider) {}

    /**
     * @param  array{invoice_id: int|string, return_type: string, return_weight: float|int|string, tested_purity?: string|null, return_value: float|int|string, refund_amount: float|int|string, condition: string, reason: string}  $data
     *
     * @throws ValidationException
     */
    public function handle(array $data, User $user): SalesReturn
    {
        return DB::transaction(function () use ($data, $user): SalesReturn {
            $invoice = Invoice::lockForUpdate()->findOrFail($data['invoice_id']);
            $this->ensureReturnable($invoice, (float) $data['return_value']);

            $return = UniqueCode::create(fn (): SalesReturn => SalesReturn::create([
                'return_no' => 'RET-'.strtoupper(Str::random(6)),
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'branch_id' => $invoice->branch_id,
                'return_type' => $data['return_type'],
                'condition' => $data['condition'],
                'return_weight' => $data['return_weight'],
                'tested_purity' => $data['tested_purity'] ?? null,
                'return_value' => $data['return_value'],
                'refund_amount' => $data['refund_amount'],
                'reason' => $data['reason'],
                'status' => 'pending_approval',
            ]));

            AuditService::log('SalesReturn', 'create', "Registered {$data['return_type']} {$return->return_no} on {$invoice->invoice_no}", $return);

            if ($user->canManage('pos')) {
                $this->decider->approve($return, $user);

                return $return;
            }

            ApprovalRequest::create([
                'branch_id' => $invoice->branch_id,
                'type' => 'refund',
                'subject_type' => Relation::getMorphAlias(SalesReturn::class),
                'subject_id' => $return->id,
                'requested_by' => $user->id,
                'status' => 'pending',
                'reason' => "Sales {$return->return_type} {$return->return_no} on {$invoice->invoice_no}: refund ".CurrencyFormatter::inr($return->refund_amount, 2),
                'payload' => [
                    'return_no' => $return->return_no,
                    'invoice_no' => $invoice->invoice_no,
                    'return_type' => $return->return_type,
                    'return_value' => (float) $return->return_value,
                    'refund_amount' => (float) $return->refund_amount,
                ],
            ]);

            return $return;
        });
    }

    /**
     * A return undoes the whole sale: approving it restores every piece on the invoice. An invoice with
     * several pieces therefore can't take a partial return value; a single-piece invoice may.
     *
     * @throws ValidationException
     */
    private function ensureReturnable(Invoice $invoice, float $returnValue): void
    {
        $errors = match (true) {
            $invoice->invoice_type === 'estimate' => ['invoice_id' => "{$invoice->invoice_no} is an estimate; nothing was sold to return."],
            $invoice->status === 'cancelled' => ['invoice_id' => "{$invoice->invoice_no} is cancelled, so it can't be returned."],
            SalesReturn::where('invoice_id', $invoice->id)->whereIn('status', ['pending_approval', 'approved'])->exists() => ['invoice_id' => "{$invoice->invoice_no} already has a sales return. Delete or reject that one first."],
            $returnValue > (float) $invoice->grand_total => ['return_value' => 'The return value can\'t be more than the invoice total of '.CurrencyFormatter::inr($invoice->grand_total, 2).'.'],
            $returnValue < (float) $invoice->grand_total
                && $invoice->items()->whereNotNull('inventory_item_id')->count() > 1 => ['return_value' => 'A return covers the whole invoice and puts all its pieces back in stock. Enter the full invoice total, or cancel and re-bill the pieces the customer keeps.'],
            default => [],
        };

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
