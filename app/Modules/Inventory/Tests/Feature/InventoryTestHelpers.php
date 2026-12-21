<?php

namespace App\Modules\Inventory\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Counter;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\Product;

/**
 * Seeded-data shortcuts shared by the Inventory domain tests. Use with RefreshDatabase.
 */
trait InventoryTestHelpers
{
    protected User $admin;

    protected Branch $headOffice;

    protected Branch $otherBranch;

    protected function setUpInventory(): void
    {
        $this->seed();
        $this->admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->headOffice = Branch::where('code', 'MUM-ZB')->firstOrFail();
        $this->otherBranch = Branch::where('code', 'MUM-BW')->firstOrFail();
        $this->actingAs($this->admin);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makePiece(array $overrides = []): InventoryItem
    {
        $product = Product::where('purity', '22K')->firstOrFail();
        $next = (int) InventoryItem::max('id') + 1;

        return InventoryItem::create($overrides + [
            'item_code' => 'JW-T'.$next,
            'barcode' => '7700000'.$next,
            'product_id' => $product->id,
            'branch_id' => $this->headOffice->id,
            'counter_id' => $this->counterIn($this->headOffice)->id,
            'gross_weight' => 10.5,
            'stone_weight' => 0.5,
            'net_weight' => 10.0,
            'purity' => '22K',
            'status' => 'available',
        ]);
    }

    protected function counterIn(Branch $branch, int $nth = 0): Counter
    {
        return Counter::where('branch_id', $branch->id)->orderBy('id')->skip($nth)->firstOrFail();
    }

    protected function assertAudited(string $module, string $action, int $times = 1): void
    {
        $this->assertSame($times, ActivityLog::where('module', $module)->where('action', $action)->count(), "Expected {$times} {$module}/{$action} audit entries.");
    }
}
