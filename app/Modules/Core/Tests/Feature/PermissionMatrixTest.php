<?php

namespace App\Modules\Core\Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_every_role_keeps_full_access_while_enforcement_is_off(): void
    {
        $artisan = $this->user('rahim@jewelerp.in');

        $this->actingAs($artisan)->get(route('settings.index'))->assertOk();
        $this->actingAs($artisan)->get(route('pos.index'))->assertOk();
        $this->assertTrue($artisan->hasRole(['admin', 'manager']));
        $this->assertTrue($artisan->canManage('pos'));
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function enforcedAccess(): array
    {
        return [
            'cashier uses POS' => ['cashier@jewelerp.in', 'pos.index', 200],
            'cashier uses schemes' => ['cashier@jewelerp.in', 'schemes.index', 200],
            'cashier is kept out of rates' => ['cashier@jewelerp.in', 'rates.index', 403],
            'cashier is kept out of settings' => ['cashier@jewelerp.in', 'settings.index', 403],
            'artisan reaches the workshop through repairs/manufacturing' => ['rahim@jewelerp.in', 'workshop.index', 200],
            'artisan is kept out of POS' => ['rahim@jewelerp.in', 'pos.index', 403],
            'manager uses inventory' => ['manager@jewelerp.in', 'inventory.index', 200],
            'manager is kept out of branches (admin only)' => ['manager@jewelerp.in', 'admin.branches', 403],
            'admin wildcard reaches settings' => ['admin@jewelerp.in', 'settings.index', 200],
            'dashboard needs no module' => ['rahim@jewelerp.in', 'dashboard', 200],
        ];
    }

    #[DataProvider('enforcedAccess')]
    public function test_enforced_matrix_controls_module_pages(string $email, string $routeName, int $status): void
    {
        $this->enforce();

        $this->actingAs($this->user($email))->get(route($routeName))->assertStatus($status);
    }

    public function test_destructive_actions_need_the_approvals_key_when_enforced(): void
    {
        $this->enforce();
        $invoice = Invoice::firstOrFail();

        $this->actingAs($this->user('cashier@jewelerp.in'))
            ->post(route('pos.cancel', $invoice))
            ->assertForbidden();
        $this->assertNotSame('cancelled', $invoice->fresh()->status);

        $manager = $this->user('manager@jewelerp.in');
        $this->assertTrue($manager->canManage('pos'));
        $this->assertFalse($this->user('cashier@jewelerp.in')->canManage('pos'));
        $this->assertFalse($this->user('cashier@jewelerp.in')->hasRole(['admin', 'manager']));
    }

    public function test_unknown_role_gets_nothing_but_the_dashboard(): void
    {
        $this->enforce();
        $intern = User::factory()->create(['role' => 'intern', 'branch_id' => $this->user('admin@jewelerp.in')->branch_id, 'is_active' => true]);

        $this->actingAs($intern)->get(route('dashboard'))->assertOk();
        $this->actingAs($intern)->get(route('pos.index'))->assertForbidden();
    }

    public function test_navigation_hides_modules_the_role_cannot_open(): void
    {
        $this->enforce();

        $this->actingAs($this->user('cashier@jewelerp.in'))
            ->get(route('pos.index'))
            ->assertOk()
            ->assertSee(route('schemes.index'))
            ->assertDontSee(route('rates.index'))
            ->assertDontSee(route('settings.index'))
            ->assertDontSee(route('admin.branches'));
    }

    public function test_only_a_full_access_role_can_turn_enforcement_on(): void
    {
        $manager = $this->user('manager@jewelerp.in');

        $this->actingAs($manager)
            ->from(route('settings.index'))
            ->post(route('settings.update'), ['business_name' => 'JewelERP', Permissions::SETTING_KEY => '1'])
            ->assertSessionHasErrors(Permissions::SETTING_KEY);
        $this->assertNotSame('1', Setting::get(Permissions::SETTING_KEY));

        $this->actingAs($this->user('admin@jewelerp.in'))
            ->post(route('settings.update'), ['business_name' => 'JewelERP', Permissions::SETTING_KEY => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame('1', Setting::get(Permissions::SETTING_KEY));

        $this->actingAs($manager)->get(route('settings.index'))->assertForbidden();
    }

    public function test_misspelt_module_key_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->user('admin@jewelerp.in')->canUseModule('point_of_sale');
    }

    private function enforce(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }
}
