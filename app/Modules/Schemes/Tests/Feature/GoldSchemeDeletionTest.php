<?php

namespace App\Modules\Schemes\Tests\Feature;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\Schemes\Models\GoldScheme;
use App\Modules\Schemes\Models\SchemeInstallment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoldSchemeDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_scheme_with_paid_installments_is_kept(): void
    {
        $scheme = GoldScheme::where('scheme_no', 'SCH-2026-001')->firstOrFail();

        $this->delete(route('schemes.destroy', $scheme))
            ->assertSessionHasErrors(['delete' => "Can't delete scheme SCH-2026-001: 2 installment(s) have been paid."]);

        $this->assertModelExists($scheme);
        $this->assertSame(11, SchemeInstallment::where('gold_scheme_id', $scheme->id)->count());
    }

    public function test_unpaid_scheme_is_deleted_with_its_schedule(): void
    {
        $scheme = $this->unpaidScheme();

        $this->delete(route('schemes.destroy', $scheme))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertModelMissing($scheme);
        $this->assertSame(0, SchemeInstallment::where('gold_scheme_id', $scheme->id)->count());
        $this->assertDatabaseHas('activity_logs', ['module' => 'GoldScheme', 'action' => 'delete']);
    }

    public function test_cashier_cannot_delete_or_see_delete_button_when_roles_are_enforced(): void
    {
        $scheme = $this->unpaidScheme();
        Setting::set(Permissions::SETTING_KEY, '1');
        $this->actingAs(User::where('email', 'cashier@jewelerp.in')->firstOrFail());

        $this->get(route('schemes.index'))->assertOk()->assertSee('SCH-NEW-1')->assertDontSee('Delete scheme SCH-NEW-1');
        $this->delete(route('schemes.destroy', $scheme))->assertForbidden();

        $this->assertModelExists($scheme);
    }

    private function unpaidScheme(): GoldScheme
    {
        $scheme = GoldScheme::create([
            'scheme_no' => 'SCH-NEW-1',
            'branch_id' => Branch::firstOrFail()->id,
            'customer_id' => Customer::firstOrFail()->id,
            'scheme_name' => 'Test Scheme',
            'monthly_amount' => 1000,
            'duration_months' => 3,
            'bonus_amount' => 0,
            'total_paid' => 0,
            'start_date' => now(),
            'maturity_date' => now()->addMonths(3),
            'status' => 'active',
        ]);

        foreach (range(1, 3) as $number) {
            SchemeInstallment::create(['gold_scheme_id' => $scheme->id, 'installment_no' => $number, 'amount' => 1000, 'due_date' => now()->addMonths($number - 1), 'status' => 'pending']);
        }

        return $scheme;
    }
}
