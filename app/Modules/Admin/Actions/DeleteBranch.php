<?php

namespace App\Modules\Admin\Actions;

use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a showroom branch that has no business history. Every table below cascades from branches, so a
 * delete would otherwise erase invoices, stock, bills, savings schemes and payroll for that branch.
 *
 * The branch's own metal rates are deleted with it, and pending requests about them are closed as rejected.
 * Left alone, the foreign key would null their branch and turn them into global rates for every branch.
 */
class DeleteBranch
{
    /** @var array<string, string> relation on Branch => label used in the refusal */
    public const DEPENDENTS = [
        'users' => 'staff member(s)',
        'invoices' => 'invoice(s)',
        'salesReturns' => 'sales return(s)',
        'inventoryItems' => 'inventory piece(s)',
        'stockMovements' => 'stock movement(s)',
        'stockAdjustments' => 'stock adjustment(s)',
        'outgoingTransfers' => 'outgoing stock transfer(s)',
        'incomingTransfers' => 'incoming stock transfer(s)',
        'consumables' => 'consumable stock item(s)',
        'oldGoldPurchases' => 'old gold receipt(s)',
        'purchaseOrders' => 'purchase order(s)',
        'purchaseInvoices' => 'purchase bill(s)',
        'goldSchemes' => 'gold scheme(s)',
        'repairJobs' => 'repair job(s)',
        'customOrders' => 'custom order(s)',
        'manufacturingOrders' => 'manufacturing order(s)',
        'vouchers' => 'voucher(s)',
        'expenses' => 'expense(s)',
        'attendances' => 'attendance record(s)',
        'salaryPayments' => 'salary payment(s)',
    ];

    /**
     * @throws ValidationException
     */
    public function handle(Branch $branch, ?User $deletedBy = null): string
    {
        return DB::transaction(function () use ($branch, $deletedBy): string {
            $branch = Branch::query()->lockForUpdate()->findOrFail($branch->id);

            if ($branch->is_head_office) {
                DeleteGuard::refuse("{$branch->name} is the head office and can't be deleted.");
            }

            DeleteGuard::ensureUnused($branch, "branch {$branch->name}", self::DEPENDENTS);

            $name = $branch->name;
            $this->deleteBranchRates($branch, $deletedBy);
            $branch->delete();

            AuditService::log('Branch', 'delete', "Deleted branch {$name}");

            return $name;
        });
    }

    /**
     * Deletes the rates published for this branch only, closing any pending approval request about them,
     * so the nullOnDelete foreign key can't promote them to global rates.
     */
    private function deleteBranchRates(Branch $branch, ?User $deletedBy): void
    {
        $rateIds = MetalRate::query()->lockForUpdate()->where('branch_id', $branch->id)->pluck('id');

        if ($rateIds->isEmpty()) {
            return;
        }

        ApprovalRequest::query()
            ->whereMorphedTo('subject', MetalRate::class)
            ->whereIn('subject_id', $rateIds)
            ->where('status', 'pending')
            ->update([
                'status' => 'rejected',
                'approved_by' => $deletedBy?->id,
                'decided_at' => now(),
                'decision_notes' => 'Branch deleted',
            ]);

        MetalRate::query()->whereKey($rateIds)->delete();
        MetalRate::forgetLatestRates();
    }
}
