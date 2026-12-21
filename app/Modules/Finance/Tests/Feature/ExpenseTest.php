<?php

namespace App\Modules\Finance\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\FinancialAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_records_an_expense_and_logs_it_without_touching_account_balances(): void
    {
        $balances = FinancialAccount::pluck('balance', 'id')->all();

        $this->post(route('finance.expenses.store'), $this->expense())->assertSessionHasNoErrors()->assertRedirect();

        $expense = Expense::latest('id')->firstOrFail();
        $this->assertSame('upi', $expense->paid_via);
        $this->assertEquals(1500, $expense->amount);
        $this->assertSame(1, ActivityLog::where('action', 'create_expense')->where('subject_id', $expense->id)->count());
        $this->assertSame($balances, FinancialAccount::pluck('balance', 'id')->all());
    }

    public function test_paid_via_must_be_one_of_the_form_options(): void
    {
        $before = Expense::count();

        $this->post(route('finance.expenses.store'), $this->expense(['paid_via' => 'credit_card']))
            ->assertSessionHasErrors('paid_via');

        $this->assertSame($before, Expense::count());
    }

    public function test_rejects_inactive_branches_and_overlong_categories(): void
    {
        $inactive = Branch::query()->firstOrFail()->replicate(['code'])->fill(['code' => 'OFF-E', 'is_active' => false]);
        $inactive->save();

        $this->post(route('finance.expenses.store'), $this->expense([
            'branch_id' => $inactive->id,
            'category' => str_repeat('c', 61),
        ]))->assertSessionHasErrors(['branch_id', 'category']);
    }

    public function test_deleting_an_expense_is_logged(): void
    {
        $expense = Expense::query()->firstOrFail();

        $this->delete(route('finance.expenses.destroy', $expense))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertModelMissing($expense);
        $this->assertSame(1, ActivityLog::where('action', 'delete_expense')->count());
    }

    /**
     * @param  array<string, string|int>  $overrides
     * @return array<string, string|int>
     */
    private function expense(array $overrides = []): array
    {
        return $overrides + [
            'branch_id' => Branch::where('is_active', true)->firstOrFail()->id,
            'category' => 'Tea & Snacks',
            'amount' => '1500',
            'expense_date' => now()->toDateString(),
            'paid_via' => 'upi',
            'description' => 'Staff tea for the week',
        ];
    }
}
