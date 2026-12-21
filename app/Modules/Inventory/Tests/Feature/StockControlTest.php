<?php

namespace App\Modules\Inventory\Tests\Feature;

use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockControlTest extends TestCase
{
    use InventoryTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInventory();
    }

    public function test_transfer_moves_the_piece_and_records_out_and_in_movements_once(): void
    {
        $item = $this->makePiece();
        $toCounter = $this->counterIn($this->otherBranch);

        $this->post(route('inventory.transfer'), [
            'inventory_item_id' => $item->id,
            'to_branch_id' => $this->otherBranch->id,
            'to_counter_id' => $toCounter->id,
            'notes' => 'Weekend exhibition',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame($this->otherBranch->id, (int) $item->branch_id);
        $this->assertSame($toCounter->id, (int) $item->counter_id);

        $transfer = StockTransfer::sole();
        $this->assertSame($this->headOffice->id, (int) $transfer->from_branch_id);
        $this->assertSame('completed', $transfer->status);
        $this->assertSame([$item->id], $transfer->items()->pluck('inventory_item_id')->all());

        $movements = StockMovement::where('inventory_item_id', $item->id)->orderBy('id')->get(['type', 'branch_id', 'reference']);
        $this->assertSame(['transfer_out', 'transfer_in'], $movements->pluck('type')->all());
        $this->assertSame([$this->headOffice->id, $this->otherBranch->id], $movements->pluck('branch_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([$transfer->transfer_no, $transfer->transfer_no], $movements->pluck('reference')->all());
        $this->assertAudited('Inventory', 'transfer');
    }

    public function test_only_available_pieces_can_be_transferred(): void
    {
        foreach (['sold', 'reserved', 'lost'] as $status) {
            $item = $this->makePiece(['status' => $status]);

            $this->post(route('inventory.transfer'), ['inventory_item_id' => $item->id, 'to_branch_id' => $this->otherBranch->id])
                ->assertSessionHasErrors('inventory_item_id');

            $this->assertSame($this->headOffice->id, (int) $item->fresh()->branch_id);
        }

        $this->assertSame(0, StockTransfer::count());
    }

    public function test_repeating_a_transfer_to_where_the_piece_already_is_is_refused(): void
    {
        $item = $this->makePiece();
        $payload = ['inventory_item_id' => $item->id, 'to_branch_id' => $this->otherBranch->id];

        $this->post(route('inventory.transfer'), $payload)->assertSessionHasNoErrors();
        $this->post(route('inventory.transfer'), $payload)->assertSessionHasErrors('to_branch_id');

        $this->assertSame(1, StockTransfer::count());
        $this->assertSame(2, StockMovement::where('inventory_item_id', $item->id)->count());
    }

    public function test_counter_move_within_the_same_branch_is_allowed_but_same_counter_is_not(): void
    {
        $item = $this->makePiece(['counter_id' => $this->counterIn($this->headOffice)->id]);

        $this->post(route('inventory.transfer'), ['inventory_item_id' => $item->id, 'to_branch_id' => $this->headOffice->id, 'to_counter_id' => $item->counter_id])
            ->assertSessionHasErrors('to_branch_id');

        $newCounter = $this->counterIn($this->headOffice, 1);
        $this->post(route('inventory.transfer'), ['inventory_item_id' => $item->id, 'to_branch_id' => $this->headOffice->id, 'to_counter_id' => $newCounter->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($newCounter->id, (int) $item->fresh()->counter_id);
    }

    public function test_piece_can_be_taken_off_its_counter_within_the_same_branch_once(): void
    {
        $item = $this->makePiece(['counter_id' => $this->counterIn($this->headOffice)->id]);
        $payload = ['inventory_item_id' => $item->id, 'to_branch_id' => $this->headOffice->id, 'to_counter_id' => null];

        $this->post(route('inventory.transfer'), $payload)->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame($this->headOffice->id, (int) $item->branch_id);
        $this->assertNull($item->counter_id);
        $this->assertNull(StockTransfer::sole()->to_counter_id);

        $this->post(route('inventory.transfer'), $payload)->assertSessionHasErrors('to_branch_id');
        $this->assertSame(1, StockTransfer::count());
    }

    public function test_destination_counter_must_belong_to_the_destination_branch(): void
    {
        $item = $this->makePiece();

        $this->post(route('inventory.transfer'), [
            'inventory_item_id' => $item->id,
            'to_branch_id' => $this->otherBranch->id,
            'to_counter_id' => $this->counterIn($this->headOffice, 1)->id,
        ])->assertSessionHasErrors(['to_counter_id' => 'That counter is not in the destination branch.']);
    }

    public function test_weight_correction_sets_net_and_keeps_gross_equal_to_net_plus_stone(): void
    {
        $item = $this->makePiece(['gross_weight' => 10.5, 'stone_weight' => 0.5, 'net_weight' => 10.0]);

        $this->post(route('inventory.adjust'), ['inventory_item_id' => $item->id, 'type' => 'weight_correction', 'new_weight' => 9.75, 'reason' => 'Re-weighed'])
            ->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertEquals(9.75, (float) $item->net_weight);
        $this->assertEquals(10.25, (float) $item->gross_weight);
        $this->assertEquals(0.5, (float) $item->stone_weight);

        $adjustment = StockAdjustment::sole();
        $this->assertEquals(10.0, (float) $adjustment->previous_weight);
        $this->assertEquals(9.75, (float) $adjustment->new_weight);
        $this->assertSame(1, StockMovement::where('reference', $adjustment->adjustment_no)->count());
        $this->assertAudited('Inventory', 'adjust');
    }

    public function test_weight_is_required_for_a_correction_and_refused_for_other_types(): void
    {
        $item = $this->makePiece();

        $this->post(route('inventory.adjust'), ['inventory_item_id' => $item->id, 'type' => 'weight_correction', 'reason' => 'Re-weighed'])
            ->assertSessionHasErrors(['new_weight' => 'Enter the corrected net weight.']);

        $this->post(route('inventory.adjust'), ['inventory_item_id' => $item->id, 'type' => 'lost', 'new_weight' => 3, 'reason' => 'Missing'])
            ->assertSessionHasErrors('new_weight');

        $this->assertSame('available', $item->fresh()->status);
        $this->assertSame(0, StockAdjustment::count());
    }

    public function test_sold_piece_is_never_adjusted(): void
    {
        $item = $this->makePiece(['status' => 'sold']);

        foreach (['damaged', 'lost', 'weight_correction', 'verification'] as $type) {
            $this->post(route('inventory.adjust'), ['inventory_item_id' => $item->id, 'type' => $type, 'new_weight' => $type === 'weight_correction' ? 1 : null, 'reason' => 'Try'])
                ->assertSessionHasErrors('inventory_item_id');
        }

        $item->refresh();
        $this->assertSame('sold', $item->status);
        $this->assertEquals(10.0, (float) $item->net_weight);
        $this->assertSame(0, StockAdjustment::count());
    }

    public function test_marking_lost_twice_is_refused_and_found_brings_it_back(): void
    {
        $item = $this->makePiece();

        $this->post(route('inventory.adjust'), ['inventory_item_id' => $item->id, 'type' => 'found', 'reason' => 'Found'])
            ->assertSessionHasErrors('inventory_item_id');

        $this->post(route('inventory.adjust'), ['inventory_item_id' => $item->id, 'type' => 'lost', 'reason' => 'Missing at audit'])->assertSessionHasNoErrors();
        $this->post(route('inventory.adjust'), ['inventory_item_id' => $item->id, 'type' => 'lost', 'reason' => 'Missing at audit'])->assertSessionHasErrors('inventory_item_id');
        $this->assertSame('lost', $item->fresh()->status);

        $this->post(route('inventory.adjust'), ['inventory_item_id' => $item->id, 'type' => 'found', 'reason' => 'Found in safe'])->assertSessionHasNoErrors();
        $this->assertSame('available', $item->fresh()->status);
        $this->assertSame(2, StockAdjustment::count());
    }

    public function test_verification_stamps_the_piece(): void
    {
        $item = $this->makePiece();

        $this->post(route('inventory.adjust'), ['inventory_item_id' => $item->id, 'type' => 'verification', 'reason' => 'Monthly audit'])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($item->fresh()->verified_at);
        $this->assertSame('available', $item->fresh()->status);
    }
}
