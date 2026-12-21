<?php

namespace App\Modules\Billing;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Billing\Models\InvoiceModification;
use App\Modules\Billing\Models\InvoicePayment;
use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Support\BusinessIdentityComposer;
use Illuminate\Support\Facades\View;

class BillingServiceProvider extends ModuleServiceProvider
{
    protected string $viewNamespace = 'billing';

    protected array $morphMap = [
        'invoice' => Invoice::class,
        'invoice_item' => InvoiceItem::class,
        'invoice_modification' => InvoiceModification::class,
        'invoice_payment' => InvoicePayment::class,
        'sales_return' => SalesReturn::class,
    ];

    public function boot(): void
    {
        parent::boot();

        View::composer('billing::invoice', BusinessIdentityComposer::class);
    }
}
