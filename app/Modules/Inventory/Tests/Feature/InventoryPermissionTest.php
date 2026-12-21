<?php

namespace App\Modules\Inventory\Tests\Feature;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\RolePermission;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryPermissionTest extends TestCase
{
    use InventoryTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInventory();
        Setting::set(Permissions::SETTING_KEY, '1');
    }

    private function stockKeeper(): User
    {
        RolePermission::create(['role' => 'stock_keeper', 'permissions' => ['inventory']]);

        return User::factory()->create(['role' => 'stock_keeper', 'branch_id' => $this->headOffice->id, 'is_active' => true]);
    }

    public function test_inventory_role_without_approvals_can_work_with_stock_but_not_delete(): void
    {
        $keeper = $this->stockKeeper();
        $item = $this->makePiece();

        $this->actingAs($keeper)->get(route('inventory.index'))
            ->assertOk()
            ->assertSee(route('inventory.transfer'))
            ->assertDontSee(route('inventory.destroy', $item));

        $this->actingAs($keeper)->delete(route('inventory.destroy', $item))->assertForbidden();
        $this->assertDatabaseHas('inventory_items', ['id' => $item->id]);

        $this->actingAs($keeper)->post(route('inventory.labels.print'), ['ids' => [$item->id]])->assertRedirect();
    }

    public function test_manager_sees_delete_buttons(): void
    {
        $item = $this->makePiece();

        $this->actingAs(User::where('email', 'manager@jewelerp.in')->firstOrFail())
            ->get(route('inventory.index'))
            ->assertOk()
            ->assertSee(route('inventory.destroy', $item));
    }

    public function test_cashier_is_kept_out_of_inventory_writes(): void
    {
        $cashier = User::where('email', 'cashier@jewelerp.in')->firstOrFail();

        $this->actingAs($cashier)->post(route('inventory.labels.print'), ['ids' => [$this->makePiece()->id]])->assertForbidden();
        $this->actingAs($cashier)->post(route('hallmark.store'), [])->assertForbidden();
    }
}
