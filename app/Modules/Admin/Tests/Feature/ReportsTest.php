<?php

namespace App\Modules\Admin\Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\OldGold\Models\OldGoldPurchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-12-15 12:00:00');
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_monthly_sales_count_only_this_month_of_this_year(): void
    {
        $before = $this->reports()->viewData('monthlySales');

        $this->invoice(['billed_at' => '2025-12-10 11:00:00', 'grand_total' => 100000]);
        $this->assertEquals($before, $this->reports()->viewData('monthlySales'));

        $this->invoice(['billed_at' => '2026-12-02 11:00:00', 'grand_total' => 2500]);
        $this->assertEquals($before + 2500, $this->reports()->viewData('monthlySales'));
    }

    public function test_sales_figures_exclude_cancelled_and_returned_invoices_and_estimates(): void
    {
        $before = $this->reports();
        $this->invoice(['status' => 'cancelled', 'grand_total' => 70000], '9K');
        $this->invoice(['status' => 'returned', 'grand_total' => 75000], '9K');
        $this->invoice(['status' => 'estimate', 'invoice_type' => 'estimate', 'grand_total' => 80000], '9K');

        $after = $this->reports();

        $this->assertEquals($before->viewData('dailySales'), $after->viewData('dailySales'));
        $this->assertEquals($before->viewData('monthlySales'), $after->viewData('monthlySales'));
        $this->assertNull($after->viewData('puritySales')->firstWhere('purity', '9K'));

        $this->invoice(['status' => 'paid', 'grand_total' => 9000], '9K');
        $nineCarat = $this->reports()->viewData('puritySales')->firstWhere('purity', '9K');
        $this->assertEquals(9000, $nineCarat->total);
        $this->assertEquals(2.5, $nineCarat->weight);
    }

    public function test_old_gold_total_counts_only_accepted_receipts(): void
    {
        OldGoldPurchase::query()->delete();
        foreach (['pending_approval' => 1000, 'rejected' => 2000, 'approved' => 4000, 'refinery_transferred' => 8000] as $status => $value) {
            $this->oldGold($status, $value);
        }

        $this->assertEquals(12000, $this->reports()->viewData('oldGoldTotal'));
    }

    private function reports(): TestResponse
    {
        return $this->get(route('admin.reports'))->assertOk();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function invoice(array $attributes, ?string $purity = null): Invoice
    {
        static $sequence = 0;
        $sequence++;

        $invoice = Invoice::create($attributes + [
            'invoice_no' => "INV-RPT-{$sequence}",
            'branch_id' => Branch::firstOrFail()->id,
            'billed_at' => now(),
            'status' => 'paid',
        ]);

        if ($purity !== null) {
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'product_name' => 'Test Ring',
                'metal_type' => 'Gold',
                'purity' => $purity,
                'net_weight' => 2.5,
                'line_total' => $invoice->grand_total,
            ]);
        }

        return $invoice;
    }

    private function oldGold(string $status, float $value): void
    {
        OldGoldPurchase::create([
            'receipt_no' => "OG-RPT-{$status}",
            'branch_id' => Branch::firstOrFail()->id,
            'item_description' => 'Old bangle',
            'gross_weight' => 10,
            'net_weight' => 10,
            'tested_purity' => '22K',
            'fine_gold_weight' => 9.16,
            'applied_rate' => 7000,
            'valuation_amount' => $value,
            'status' => $status,
        ]);
    }
}
