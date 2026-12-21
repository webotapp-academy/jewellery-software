<?php

namespace App\Modules\Crm\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_registers_customer_with_generated_code_and_audit_line(): void
    {
        $this->from(route('crm.index'))
            ->post(route('crm.store'), $this->payload(['phone' => '+91 98765-43210', 'pan_number' => 'abcde1234f']))
            ->assertRedirect(route('crm.index'))
            ->assertSessionHasNoErrors();

        $customer = Customer::where('name', 'Meera Iyer')->firstOrFail();
        $this->assertSame('9876543210', $customer->phone);
        $this->assertSame('ABCDE1234F', $customer->pan_number);
        $this->assertSame('CUST-0003', $customer->customer_code);
        $this->assertEquals(0, $customer->credit_limit);
        $this->assertDatabaseHas('activity_logs', ['module' => 'CRM', 'action' => 'create', 'subject_id' => $customer->id]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function phoneFormats(): array
    {
        return [
            'spaces and +91' => ['+91 98765 43210', '9876543210'],
            'leading zero and dash' => ['098765-43210', '9876543210'],
            '91 without plus' => ['919876543210', '9876543210'],
            'dots and brackets' => ['(98765) 43.210', '9876543210'],
            'international' => ['+44 20 7946 0958', '+442079460958'],
        ];
    }

    #[DataProvider('phoneFormats')]
    public function test_phone_is_normalised_before_saving(string $typed, string $stored): void
    {
        $this->post(route('crm.store'), $this->payload(['phone' => $typed]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('customers', ['name' => 'Meera Iyer', 'phone' => $stored]);
    }

    public function test_same_mobile_typed_differently_is_rejected_as_duplicate(): void
    {
        foreach (['+91 98201 12233', '098201-12233', '9820112233'] as $typed) {
            $this->post(route('crm.store'), $this->payload(['phone' => $typed]))
                ->assertSessionHasErrors(['phone' => 'A customer with this mobile number already exists.']);
        }

        $this->assertSame(0, Customer::where('name', 'Meera Iyer')->count());
    }

    public function test_rejects_malformed_phone_pan_tier_and_future_birth_date(): void
    {
        $this->post(route('crm.store'), $this->payload([
            'phone' => '12345',
            'pan_number' => 'ABC1234',
            'group_tier' => 'platinum',
            'dob' => now()->addDay()->toDateString(),
            'credit_limit' => -1,
        ]))->assertSessionHasErrors(['phone', 'pan_number', 'group_tier', 'dob', 'credit_limit']);

        $this->assertSame(2, Customer::count());
    }

    public function test_backfill_normalises_phones_saved_before_normalisation_so_duplicates_are_caught(): void
    {
        $legacyId = DB::table('customers')->insertGetId(['customer_code' => 'CUST-OLD1', 'name' => 'Legacy Customer', 'phone' => '+91 98765 43210', 'group_tier' => 'standard']);

        $this->phoneBackfillMigration()->up();

        $this->assertSame('9876543210', DB::table('customers')->where('id', $legacyId)->value('phone'));
        $this->post(route('crm.store'), $this->payload(['phone' => '9876543210']))
            ->assertSessionHasErrors(['phone' => 'A customer with this mobile number already exists.']);
        $this->assertSame(0, Customer::where('name', 'Meera Iyer')->count());
    }

    public function test_backfill_leaves_colliding_rows_alone_and_logs_only_a_count(): void
    {
        Log::spy();
        $collidingId = DB::table('customers')->insertGetId(['customer_code' => 'CUST-OLD2', 'name' => 'Same Mobile As Priya', 'phone' => '+91 98201 12233', 'group_tier' => 'standard']);

        $this->phoneBackfillMigration()->up();

        $this->assertSame('+91 98201 12233', DB::table('customers')->where('id', $collidingId)->value('phone'));
        $this->assertSame(1, Customer::where('phone', '9820112233')->count());
        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context = []): bool {
            $logged = $message.json_encode($context);

            return ($context['skipped'] ?? null) === 1 && ! str_contains($logged, '9820') && ! str_contains($logged, '98201');
        });
    }

    public function test_code_generation_steps_past_a_code_that_is_already_taken(): void
    {
        Customer::create(['customer_code' => 'CUST-0004', 'name' => 'Imported', 'phone' => '9000000001', 'group_tier' => 'standard']);

        $this->post(route('crm.store'), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame('CUST-0005', Customer::where('name', 'Meera Iyer')->value('customer_code'));
        $this->assertSame(1, ActivityLog::where('module', 'CRM')->where('action', 'create')->count());
    }

    private function phoneBackfillMigration(): Migration
    {
        return require __DIR__.'/../../database/migrations/2026_12_21_000008_normalise_customer_phones.php';
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Meera Iyer',
            'phone' => '9876543210',
            'email' => 'meera@example.com',
            'group_tier' => 'gold',
            'credit_limit' => '',
        ];
    }
}
