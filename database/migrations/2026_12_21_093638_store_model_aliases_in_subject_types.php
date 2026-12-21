<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * approval_requests and activity_logs stored the subject's PHP class name (App\Models\MetalRate). They now
 * store the morph alias (metal_rate), so moving a model to another namespace never orphans old rows.
 * The class names below are the old ones, written out on purpose: they must not follow the classes.
 */
return new class extends Migration
{
    /** @var array<string, string> alias => class name stored before this migration */
    private const OLD_CLASS_NAMES = [
        'activity_log' => 'App\\Models\\ActivityLog',
        'approval_request' => 'App\\Models\\ApprovalRequest',
        'attendance' => 'App\\Models\\Attendance',
        'branch' => 'App\\Models\\Branch',
        'category' => 'App\\Models\\Category',
        'consumable' => 'App\\Models\\Consumable',
        'counter' => 'App\\Models\\Counter',
        'custom_order' => 'App\\Models\\CustomOrder',
        'customer' => 'App\\Models\\Customer',
        'customer_feedback' => 'App\\Models\\CustomerFeedback',
        'customer_wishlist' => 'App\\Models\\CustomerWishlist',
        'diamond_rate_config' => 'App\\Models\\DiamondRateConfig',
        'diamond_stone' => 'App\\Models\\DiamondStone',
        'expense' => 'App\\Models\\Expense',
        'financial_account' => 'App\\Models\\FinancialAccount',
        'gold_scheme' => 'App\\Models\\GoldScheme',
        'hallmark_record' => 'App\\Models\\HallmarkRecord',
        'inventory_item' => 'App\\Models\\InventoryItem',
        'invoice' => 'App\\Models\\Invoice',
        'invoice_item' => 'App\\Models\\InvoiceItem',
        'invoice_modification' => 'App\\Models\\InvoiceModification',
        'invoice_payment' => 'App\\Models\\InvoicePayment',
        'label_print_log' => 'App\\Models\\LabelPrintLog',
        'leave_request' => 'App\\Models\\LeaveRequest',
        'login_history' => 'App\\Models\\LoginHistory',
        'loyalty_transaction' => 'App\\Models\\LoyaltyTransaction',
        'manufacturing_order' => 'App\\Models\\ManufacturingOrder',
        'marketing_campaign' => 'App\\Models\\MarketingCampaign',
        'metal_rate' => 'App\\Models\\MetalRate',
        'old_gold_purchase' => 'App\\Models\\OldGoldPurchase',
        'product' => 'App\\Models\\Product',
        'purchase_invoice' => 'App\\Models\\PurchaseInvoice',
        'purchase_order' => 'App\\Models\\PurchaseOrder',
        'repair_job' => 'App\\Models\\RepairJob',
        'role_permission' => 'App\\Models\\RolePermission',
        'salary_payment' => 'App\\Models\\SalaryPayment',
        'sales_return' => 'App\\Models\\SalesReturn',
        'scheme_installment' => 'App\\Models\\SchemeInstallment',
        'setting' => 'App\\Models\\Setting',
        'stock_adjustment' => 'App\\Models\\StockAdjustment',
        'stock_movement' => 'App\\Models\\StockMovement',
        'stock_transfer' => 'App\\Models\\StockTransfer',
        'stock_transfer_item' => 'App\\Models\\StockTransferItem',
        'subcategory' => 'App\\Models\\Subcategory',
        'supplier' => 'App\\Models\\Supplier',
        'supplier_payment' => 'App\\Models\\SupplierPayment',
        'user' => 'App\\Models\\User',
        'voucher' => 'App\\Models\\Voucher',
    ];

    public function up(): void
    {
        $this->rewrite(array_flip(self::OLD_CLASS_NAMES));
    }

    public function down(): void
    {
        $this->rewrite(self::OLD_CLASS_NAMES);
    }

    /**
     * @param  array<string, string>  $replacements  stored value => new value
     */
    private function rewrite(array $replacements): void
    {
        foreach (['approval_requests', 'activity_logs'] as $table) {
            foreach ($replacements as $from => $to) {
                DB::table($table)->where('subject_type', $from)->update(['subject_type' => $to]);
            }
        }
    }
};
