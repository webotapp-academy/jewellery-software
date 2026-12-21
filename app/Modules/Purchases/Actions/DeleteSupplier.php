<?php

namespace App\Modules\Purchases\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Purchases\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteSupplier
{
    /**
     * Deletes a supplier that nothing refers to. Bills and payments cascade from suppliers and
     * products, stock pieces and stones lose their source, so any of them blocks the delete.
     *
     * @throws ValidationException when the supplier still has history
     */
    public function handle(Supplier $supplier): void
    {
        DB::transaction(function () use ($supplier): void {
            $locked = Supplier::whereKey($supplier->getKey())->lockForUpdate()->first()
                ?? DeleteGuard::refuse("Supplier {$supplier->name} was already deleted.");

            DeleteGuard::ensureUnused($locked, $locked->name, [
                'purchaseInvoices' => 'purchase bill(s)',
                'payments' => 'supplier payment(s)',
                'purchaseOrders' => 'purchase order(s)',
                'products' => 'product(s)',
                'inventoryItems' => 'stock piece(s)',
                'diamondStones' => 'diamond stone(s)',
            ]);

            $locked->delete();

            AuditService::log('Suppliers', 'delete', "Deleted supplier {$locked->name} ({$locked->code})");
        });
    }
}
