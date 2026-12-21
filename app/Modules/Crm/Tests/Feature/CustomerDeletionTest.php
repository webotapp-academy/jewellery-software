<?php

namespace App\Modules\Crm\Tests\Feature;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\OldGold\Models\OldGoldPurchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_customer_without_history_is_deleted_and_audited(): void
    {
        $customer = $this->plainCustomer();

        $this->delete(route('crm.customers.destroy', $customer))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertModelMissing($customer);
        $this->assertDatabaseHas('activity_logs', ['module' => 'CRM', 'action' => 'delete_customer']);
    }

    public function test_customer_with_invoices_old_gold_and_custom_orders_is_kept(): void
    {
        $customer = Customer::where('customer_code', 'CUST-001')->firstOrFail();

        $this->delete(route('crm.customers.destroy', $customer))
            ->assertSessionHasErrors(['delete' => "Can't delete Priya Singhania: it still has 1 invoice(s), 1 custom order(s) and 1 old-gold receipt(s)."]);

        $this->assertModelExists($customer);
    }

    public function test_customer_with_gold_scheme_and_repair_job_is_kept_with_savings(): void
    {
        $customer = Customer::where('customer_code', 'CUST-002')->firstOrFail();
        $installments = $customer->goldSchemes()->firstOrFail()->installments()->count();

        $this->delete(route('crm.customers.destroy', $customer))
            ->assertSessionHasErrors(['delete' => "Can't delete Rohan Mehta: it still has 1 gold scheme(s) and 1 repair job(s)."]);

        $this->assertModelExists($customer);
        $this->assertSame($installments, $customer->goldSchemes()->firstOrFail()->installments()->count());
    }

    public function test_customer_with_only_an_old_gold_receipt_is_kept(): void
    {
        $customer = $this->plainCustomer();
        OldGoldPurchase::create([
            'receipt_no' => 'OG-CRM-1', 'branch_id' => Branch::firstOrFail()->id, 'customer_id' => $customer->id,
            'item_description' => 'Old chain', 'gross_weight' => 5, 'net_weight' => 5, 'tested_purity' => '22K',
            'purity_pct' => 91.6, 'fine_gold_weight' => 4.58, 'applied_rate' => 7500, 'valuation_amount' => 34350,
            'settlement_type' => 'cash', 'customer_declaration' => true, 'status' => 'pending_approval',
        ]);

        $this->delete(route('crm.customers.destroy', $customer))->assertSessionHasErrors('delete');

        $this->assertModelExists($customer);
    }

    public function test_customer_with_outstanding_balance_is_kept(): void
    {
        $customer = $this->plainCustomer(['outstanding_balance' => 1500]);

        $this->delete(route('crm.customers.destroy', $customer))
            ->assertSessionHasErrors(['delete' => "Can't delete Test Walk-in: they have an outstanding balance of ₹1,500.00."]);

        $this->assertModelExists($customer);
    }

    public function test_cashier_cannot_delete_or_see_delete_button_when_roles_are_enforced(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
        $customer = $this->plainCustomer();
        $this->actingAs(User::where('email', 'cashier@jewelerp.in')->firstOrFail());

        $this->get(route('crm.index'))->assertOk()->assertSee('Test Walk-in')->assertDontSee('Delete customer Test Walk-in?');
        $this->delete(route('crm.customers.destroy', $customer))->assertForbidden();

        $this->assertModelExists($customer);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function plainCustomer(array $attributes = []): Customer
    {
        return Customer::create($attributes + [
            'customer_code' => 'CUST-TEST',
            'name' => 'Test Walk-in',
            'phone' => '9000011111',
            'group_tier' => 'standard',
        ]);
    }
}
