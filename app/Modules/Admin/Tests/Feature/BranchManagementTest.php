<?php

namespace App\Modules\Admin\Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Counter;
use App\Modules\Core\Models\User;
use App\Modules\Finance\Models\Expense;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BranchManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_creates_a_branch_and_audits_it(): void
    {
        $this->post(route('admin.branches.store'), [
            'name' => 'Pune Camp Showroom',
            'code' => 'PUN-CP',
            'phone' => '+91 20 2612 0000',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'gstin' => '27AABCS1429B1Z5',
            'address' => 'MG Road, Camp',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $branch = Branch::where('code', 'PUN-CP')->firstOrFail();
        $this->assertSame('Pune', $branch->city);
        $this->assertDatabaseHas('activity_logs', ['module' => 'Branch', 'action' => 'create', 'subject_id' => $branch->id]);
    }

    public function test_a_blank_state_falls_back_to_the_default_instead_of_failing(): void
    {
        $this->post(route('admin.branches.store'), ['name' => 'Thane Outlet', 'code' => 'THN-1', 'state' => ''])
            ->assertSessionHasNoErrors();

        $this->assertSame('Maharashtra', Branch::where('code', 'THN-1')->firstOrFail()->state);
    }

    public function test_rejects_a_duplicate_or_overlong_code(): void
    {
        $this->post(route('admin.branches.store'), ['name' => 'Copy', 'code' => 'MUM-ZB'])->assertSessionHasErrors('code');
        $this->post(route('admin.branches.store'), ['name' => 'Long', 'code' => str_repeat('X', 21)])->assertSessionHasErrors('code');

        $this->assertSame(2, Branch::count());
    }

    public function test_deletes_a_branch_without_history_along_with_its_counters(): void
    {
        $branch = Branch::create(['name' => 'Pop-up Stall', 'code' => 'POP-1']);
        $counter = Counter::create(['branch_id' => $branch->id, 'name' => 'Main', 'code' => 'POP-M1']);

        $this->delete(route('admin.branches.destroy', $branch))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertModelMissing($branch);
        $this->assertModelMissing($counter);
        $this->assertDatabaseHas('activity_logs', ['module' => 'Branch', 'action' => 'delete']);
    }

    public function test_deleting_a_branch_removes_its_own_rates_instead_of_making_them_global(): void
    {
        $globalRate = MetalRate::latestRate('Gold', '22K');
        $branch = Branch::create(['name' => 'Pop-up Stall', 'code' => 'POP-1']);
        $branchRate = MetalRate::create([
            'branch_id' => $branch->id, 'metal_type' => 'Gold', 'purity' => '22K',
            'rate_per_gram' => 99, 'effective_at' => now(), 'status' => 'approved',
        ]);
        $pendingRate = MetalRate::create([
            'branch_id' => $branch->id, 'metal_type' => 'Gold', 'purity' => '24K',
            'rate_per_gram' => 120, 'effective_at' => now(), 'status' => 'pending',
        ]);
        $approval = ApprovalRequest::create([
            'branch_id' => $branch->id,
            'type' => 'rate_change',
            'subject_type' => Relation::getMorphAlias(MetalRate::class),
            'subject_id' => $pendingRate->id,
            'requested_by' => auth()->id(),
        ]);

        $this->delete(route('admin.branches.destroy', $branch))->assertRedirect()->assertSessionHasNoErrors();

        MetalRate::forgetLatestRates();
        $this->assertModelMissing($branchRate);
        $this->assertModelMissing($pendingRate);
        $this->assertEqualsWithDelta($globalRate, MetalRate::latestRate('Gold', '22K'), 0.001);
        $approval->refresh();
        $this->assertSame('rejected', $approval->status);
        $this->assertSame('Branch deleted', $approval->decision_notes);
    }

    public function test_branch_sales_leave_out_estimates_and_cancelled_invoices(): void
    {
        $branch = Branch::create(['name' => 'Andheri Kiosk', 'code' => 'AND-K']);
        Invoice::create(['invoice_no' => 'INV-AND-1', 'branch_id' => $branch->id, 'billed_at' => now(), 'grand_total' => 5000]);
        Invoice::create(['invoice_no' => 'EST-AND-1', 'branch_id' => $branch->id, 'billed_at' => now(), 'grand_total' => 70000, 'invoice_type' => 'estimate', 'status' => 'estimate']);
        Invoice::create(['invoice_no' => 'CAN-AND-1', 'branch_id' => $branch->id, 'billed_at' => now(), 'grand_total' => 30000, 'status' => 'cancelled']);

        $branches = $this->get(route('admin.branches'))->assertOk()->viewData('branches');

        $this->assertEqualsWithDelta(5000, (float) $branches->firstWhere('id', $branch->id)->total_sales, 0.001);
    }

    public function test_refuses_to_delete_the_head_office(): void
    {
        $headOffice = Branch::where('is_head_office', true)->firstOrFail();

        $this->delete(route('admin.branches.destroy', $headOffice))->assertSessionHasErrors('delete');

        $this->assertModelExists($headOffice);
    }

    public function test_refuses_to_delete_a_branch_with_history_and_names_what_depends_on_it(): void
    {
        $branch = Branch::create(['name' => 'Andheri Kiosk', 'code' => 'AND-K']);
        User::create([
            'branch_id' => $branch->id,
            'name' => 'Kiosk Staff',
            'email' => 'kiosk@example.test',
            'password' => Hash::make('secret-pass'),
            'role' => 'salesperson',
        ]);
        $invoice = Invoice::create(['invoice_no' => 'INV-AND-1', 'branch_id' => $branch->id, 'billed_at' => now(), 'grand_total' => 5000]);
        Expense::create(['branch_id' => $branch->id, 'category' => 'Rent', 'amount' => 1000, 'expense_date' => today(), 'description' => 'Kiosk rent']);

        $this->delete(route('admin.branches.destroy', $branch))
            ->assertSessionHasErrors(['delete' => "Can't delete branch Andheri Kiosk: it still has 1 staff member(s), 1 invoice(s) and 1 expense(s)."]);

        $this->assertModelExists($branch);
        $this->assertModelExists($invoice);
    }

    public function test_seeded_branch_with_sales_and_stock_is_kept(): void
    {
        $bandra = Branch::where('code', 'MUM-BW')->firstOrFail();

        $this->delete(route('admin.branches.destroy', $bandra))->assertSessionHasErrors('delete');

        $this->assertModelExists($bandra);
    }
}
