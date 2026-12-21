<?php

namespace App\Modules\Purchases;

use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Purchases\Models\PurchaseInvoice;
use App\Modules\Purchases\Models\PurchaseOrder;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Purchases\Models\SupplierPayment;

class PurchasesServiceProvider extends ModuleServiceProvider
{
    protected string $viewNamespace = 'purchases';

    protected array $morphMap = [
        'purchase_invoice' => PurchaseInvoice::class,
        'purchase_order' => PurchaseOrder::class,
        'supplier' => Supplier::class,
        'supplier_payment' => SupplierPayment::class,
    ];
}
