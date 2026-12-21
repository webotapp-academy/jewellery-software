<?php

namespace App\Modules\Finance\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Finance\Actions\DeleteVoucher;
use App\Modules\Finance\Models\FinancialAccount;
use App\Modules\Finance\Models\Voucher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VoucherTest extends TestCase
{
    use RefreshDatabase;

    private FinancialAccount $cash;

    private FinancialAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());

        $this->cash = FinancialAccount::create(['code' => 'T-CASH', 'name' => 'Test Cash', 'type' => 'cash', 'balance' => 10000]);
        $this->bank = FinancialAccount::create(['code' => 'T-BANK', 'name' => 'Test Bank', 'type' => 'bank', 'balance' => 50000]);
    }

    /**
     * @return array<string, array{string, bool, float, float}>
     */
    public static function balanceEffects(): array
    {
        return [
            'receipt adds to the account' => ['receipt', false, 12500, 50000],
            'payment takes from the account' => ['payment', false, 7500, 50000],
            'contra moves to the second account' => ['contra', true, 7500, 52500],
            'journal moves nothing' => ['journal', false, 10000, 50000],
        ];
    }

    #[DataProvider('balanceEffects')]
    public function test_posting_applies_the_voucher_type_to_the_balances(string $type, bool $withContra, float $cashAfter, float $bankAfter): void
    {
        $this->post(route('finance.vouchers.store'), $this->voucher([
            'type' => $type,
            'contra_account_id' => $withContra ? $this->bank->id : '',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertEquals($cashAfter, $this->cash->refresh()->balance);
        $this->assertEquals($bankAfter, $this->bank->refresh()->balance);

        $voucher = Voucher::latest('id')->firstOrFail();
        $this->assertSame($type, $voucher->type);
        $this->assertSame($withContra ? $this->bank->id : null, $voucher->contra_account_id);
        $this->assertSame($type !== 'journal', $voucher->balance_applied);
        $this->assertSame(1, ActivityLog::where('action', 'create_voucher')->where('subject_id', $voucher->id)->count());
    }

    #[DataProvider('balanceEffects')]
    public function test_deleting_reverses_exactly_what_posting_applied(string $type, bool $withContra): void
    {
        $this->post(route('finance.vouchers.store'), $this->voucher([
            'type' => $type,
            'contra_account_id' => $withContra ? $this->bank->id : '',
        ]))->assertSessionHasNoErrors();
        $voucher = Voucher::latest('id')->firstOrFail();

        $this->delete(route('finance.vouchers.destroy', $voucher))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertModelMissing($voucher);
        $this->assertEquals(10000, $this->cash->refresh()->balance);
        $this->assertEquals(50000, $this->bank->refresh()->balance);
        $this->assertSame(1, ActivityLog::where('action', 'delete_voucher')->count());
    }

    public function test_a_payment_larger_than_the_balance_is_refused(): void
    {
        $before = Voucher::count();

        $this->post(route('finance.vouchers.store'), $this->voucher(['type' => 'payment', 'amount' => '10000.01']))
            ->assertSessionHasErrors('amount');

        $this->assertStringContainsString('Test Cash has ₹10,000.00', session('errors')->first('amount'));
        $this->assertEquals(10000, $this->cash->refresh()->balance);
        $this->assertSame($before, Voucher::count());
    }

    public function test_a_contra_larger_than_the_source_balance_is_refused(): void
    {
        $this->post(route('finance.vouchers.store'), $this->voucher(['type' => 'contra', 'contra_account_id' => $this->bank->id, 'amount' => '20000']))
            ->assertSessionHasErrors('amount');

        $this->assertEquals(10000, $this->cash->refresh()->balance);
        $this->assertEquals(50000, $this->bank->refresh()->balance);
    }

    public function test_a_contra_needs_a_second_account_that_differs_from_the_first(): void
    {
        $this->post(route('finance.vouchers.store'), $this->voucher(['type' => 'contra', 'contra_account_id' => '']))
            ->assertSessionHasErrors(['contra_account_id' => 'Choose the account a contra voucher moves the money to.']);

        $this->post(route('finance.vouchers.store'), $this->voucher(['type' => 'contra', 'contra_account_id' => $this->cash->id]))
            ->assertSessionHasErrors(['contra_account_id' => 'A contra voucher must move money to a different account.']);

        $this->assertEquals(10000, $this->cash->refresh()->balance);
    }

    public function test_only_a_contra_takes_a_second_account(): void
    {
        $this->post(route('finance.vouchers.store'), $this->voucher(['type' => 'receipt', 'contra_account_id' => $this->bank->id]))
            ->assertSessionHasErrors('contra_account_id');

        $this->assertEquals(10000, $this->cash->refresh()->balance);
    }

    public function test_rejects_unknown_types_inactive_branches_and_long_narrations(): void
    {
        $inactive = Branch::query()->firstOrFail()->replicate(['code'])->fill(['code' => 'OFF-V', 'is_active' => false]);
        $inactive->save();

        $this->post(route('finance.vouchers.store'), $this->voucher([
            'type' => 'gift',
            'branch_id' => $inactive->id,
            'narration' => str_repeat('x', 256),
        ]))->assertSessionHasErrors(['type', 'branch_id', 'narration']);
    }

    public function test_deleting_is_refused_when_the_reversal_would_take_an_account_below_zero(): void
    {
        $this->post(route('finance.vouchers.store'), $this->voucher(['type' => 'receipt', 'amount' => '5000']))->assertSessionHasNoErrors();
        $receipt = Voucher::latest('id')->firstOrFail();
        $this->post(route('finance.vouchers.store'), $this->voucher(['type' => 'payment', 'amount' => '15000']))->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->cash->refresh()->balance);

        $this->delete(route('finance.vouchers.destroy', $receipt))->assertSessionHasErrors('delete');

        $this->assertStringContainsString('reversing it would take Test Cash', session('errors')->first('delete'));
        $this->assertModelExists($receipt);
        $this->assertEquals(0, $this->cash->refresh()->balance);
    }

    public function test_a_repeated_delete_of_the_same_voucher_reverses_only_once(): void
    {
        $this->post(route('finance.vouchers.store'), $this->voucher(['type' => 'receipt', 'amount' => '2000']))->assertSessionHasNoErrors();
        $voucher = Voucher::latest('id')->firstOrFail();
        $action = app(DeleteVoucher::class);

        $action->handle($voucher);

        try {
            $action->handle($voucher);
            $this->fail('The second delete should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('already deleted', $exception->errors()['delete'][0]);
        }

        $this->assertEquals(10000, $this->cash->refresh()->balance);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function legacyUnappliedVouchers(): array
    {
        return [
            'contra without a second account' => ['contra', false],
            'contra with a second account' => ['contra', true],
            'journal' => ['journal', false],
        ];
    }

    #[DataProvider('legacyUnappliedVouchers')]
    public function test_a_legacy_voucher_that_applied_nothing_deletes_without_touching_balances(string $type, bool $withContra): void
    {
        $voucher = $this->legacyVoucher($type, $withContra ? $this->bank->id : null, false);

        $this->delete(route('finance.vouchers.destroy', $voucher))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertModelMissing($voucher);
        $this->assertEquals(10000, $this->cash->refresh()->balance);
        $this->assertEquals(50000, $this->bank->refresh()->balance);
        $this->assertSame(1, ActivityLog::where('action', 'delete_voucher')->count());
    }

    public function test_an_applied_contra_whose_second_account_was_deleted_is_refused_with_that_reason(): void
    {
        $other = FinancialAccount::create(['code' => 'T-OTHER', 'name' => 'Closed Account', 'type' => 'bank', 'balance' => 0]);
        $this->post(route('finance.vouchers.store'), $this->voucher(['type' => 'contra', 'contra_account_id' => $other->id]))->assertSessionHasNoErrors();
        $voucher = Voucher::latest('id')->firstOrFail();
        $other->delete();

        $this->delete(route('finance.vouchers.destroy', $voucher))->assertSessionHasErrors('delete');

        $this->assertStringContainsString('the account it moved money to no longer exists', session('errors')->first('delete'));
        $this->assertModelExists($voucher);
        $this->assertEquals(7500, $this->cash->refresh()->balance);
    }

    public function test_backfill_marks_legacy_receipts_and_payments_applied_and_contras_and_journals_not(): void
    {
        $migration = $this->balanceAppliedMigration();
        $migration->down();

        $ids = [];
        foreach (['receipt', 'payment', 'contra', 'journal'] as $type) {
            $ids[$type] = DB::table('vouchers')->insertGetId([
                'voucher_no' => 'LEG-'.strtoupper($type),
                'branch_id' => Branch::query()->firstOrFail()->id,
                'type' => $type,
                'account_id' => $this->cash->id,
                'amount' => 100,
                'voucher_date' => now()->toDateString(),
                'narration' => 'Legacy',
            ]);
        }

        $migration->up();

        $this->assertTrue(Voucher::findOrFail($ids['receipt'])->balance_applied);
        $this->assertTrue(Voucher::findOrFail($ids['payment'])->balance_applied);
        $this->assertFalse(Voucher::findOrFail($ids['contra'])->balance_applied);
        $this->assertFalse(Voucher::findOrFail($ids['journal'])->balance_applied);
    }

    /**
     * @param  array<string, string|int>  $overrides
     * @return array<string, string|int>
     */
    private function voucher(array $overrides = []): array
    {
        return $overrides + [
            'branch_id' => Branch::where('is_active', true)->firstOrFail()->id,
            'type' => 'receipt',
            'account_id' => $this->cash->id,
            'amount' => '2500',
            'voucher_date' => now()->toDateString(),
            'narration' => 'Test voucher',
        ];
    }

    private function legacyVoucher(string $type, ?int $contraAccountId, bool $balanceApplied): Voucher
    {
        return Voucher::create([
            'voucher_no' => 'VCH-LEGACY-'.strtoupper($type),
            'branch_id' => Branch::query()->firstOrFail()->id,
            'type' => $type,
            'account_id' => $this->cash->id,
            'contra_account_id' => $contraAccountId,
            'amount' => 2500,
            'voucher_date' => now()->toDateString(),
            'narration' => 'Posted before balances were tracked',
            'balance_applied' => $balanceApplied,
        ]);
    }

    private function balanceAppliedMigration(): Migration
    {
        return require __DIR__.'/../../database/migrations/2026_12_21_000009_add_balance_applied_to_vouchers.php';
    }
}
