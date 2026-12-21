<?php

namespace App\Modules\Finance\Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\Voucher;
use App\Modules\Purchases\Models\PurchaseInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_headline_totals_match_the_underlying_records(): void
    {
        $sales = Invoice::where('status', '!=', 'cancelled');

        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail())
            ->get(route('finance.index'))
            ->assertOk()
            ->assertViewHas('totalSales', (float) (clone $sales)->sum('grand_total'))
            ->assertViewHas('totalCgst', (float) (clone $sales)->sum('cgst_amount'))
            ->assertViewHas('netReceivables', (float) (clone $sales)->sum('balance_due'))
            ->assertViewHas('totalPurchases', (float) PurchaseInvoice::sum('total_amount'))
            ->assertViewHas('inputGst', (float) PurchaseInvoice::sum('gst_amount'))
            ->assertViewHas('netPayables', (float) PurchaseInvoice::get()->sum(fn (PurchaseInvoice $bill): float => $bill->total_amount - $bill->paid_amount))
            ->assertViewHas('totalExpenses', (float) Expense::sum('amount'))
            ->assertSee('Move to account')
            ->assertSee('x-show="voucherType === \'contra\'"', false)
            ->assertSee('x-bind:disabled="voucherType !== \'contra\'"', false);
    }

    public function test_with_enforcement_on_an_accountant_posts_but_cannot_delete(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
        $accountant = User::factory()->create(['role' => 'accountant', 'is_active' => true]);
        $voucher = Voucher::query()->firstOrFail();
        $expense = Expense::query()->firstOrFail();

        $html = $this->actingAs($accountant)->get(route('finance.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('finance.vouchers.store'), $html);
        $this->assertStringNotContainsString(route('finance.vouchers.destroy', $voucher), $html);
        $this->assertStringNotContainsString(route('finance.expenses.destroy', $expense), $html);

        $this->actingAs($accountant)->delete(route('finance.vouchers.destroy', $voucher))->assertForbidden();
        $this->actingAs($accountant)->delete(route('finance.expenses.destroy', $expense))->assertForbidden();
        $this->assertModelExists($voucher);
        $this->assertModelExists($expense);
    }
}
