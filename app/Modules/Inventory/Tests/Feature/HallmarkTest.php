<?php

namespace App\Modules\Inventory\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Inventory\Models\HallmarkRecord;
use App\Modules\Inventory\Models\InventoryItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HallmarkTest extends TestCase
{
    use InventoryTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInventory();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function hallmarkPayload(InventoryItem $item, array $overrides = []): array
    {
        return $overrides + [
            'inventory_item_id' => $item->id,
            'center_name' => 'BIS Mumbai Assaying Center',
            'dispatch_date' => now()->subDays(3)->toDateString(),
            'status' => 'verified',
            'huid' => 'hm12ab',
        ];
    }

    public function test_verified_hallmark_links_the_huid_to_the_piece_in_one_step(): void
    {
        $item = $this->makePiece();

        $this->post(route('hallmark.store'), $this->hallmarkPayload($item, ['charges' => null]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $record = HallmarkRecord::where('inventory_item_id', $item->id)->sole();
        $this->assertSame('HM12AB', $record->huid);
        $this->assertSame('22K', $record->purity_verified);
        $this->assertEquals(45, (float) $record->charges);
        $this->assertNotNull($record->receipt_date);

        $item->refresh();
        $this->assertSame('HM12AB', $item->huid);
        $this->assertSame('BIS Mumbai Assaying Center', $item->hallmark_center);
        $this->assertNotNull($item->hallmark_date);
        $this->assertAudited('Hallmark', 'create');
    }

    public function test_huid_of_another_piece_is_refused_without_leaving_a_record(): void
    {
        $owner = $this->makePiece(['huid' => 'HM12AB']);
        $item = $this->makePiece();

        $this->post(route('hallmark.store'), $this->hallmarkPayload($item))
            ->assertSessionHasErrors(['huid' => 'This HUID is already linked to another piece.']);

        $this->assertSame(0, HallmarkRecord::where('inventory_item_id', $item->id)->count());
        $this->assertNull($item->fresh()->huid);
        $this->assertSame('HM12AB', $owner->fresh()->huid);
    }

    public function test_huid_in_another_pieces_hallmark_history_is_refused(): void
    {
        $other = $this->makePiece();
        HallmarkRecord::create(['inventory_item_id' => $other->id, 'center_name' => 'X', 'dispatch_date' => now(), 'huid' => 'HM12AB', 'status' => 'received']);
        $item = $this->makePiece();

        $this->post(route('hallmark.store'), $this->hallmarkPayload($item))->assertSessionHasErrors('huid');
    }

    public function test_piece_carrying_a_recorded_different_huid_is_not_overwritten(): void
    {
        $item = $this->makePiece(['huid' => 'OLD001']);
        HallmarkRecord::create(['inventory_item_id' => $item->id, 'center_name' => 'X', 'dispatch_date' => now(), 'huid' => 'OLD001', 'status' => 'verified']);

        $this->post(route('hallmark.store'), $this->hallmarkPayload($item))
            ->assertSessionHasErrors(['huid' => "Piece {$item->item_code} already carries HUID OLD001. Delete that hallmark record first if the HUID really has to change."]);

        $this->assertSame('OLD001', $item->fresh()->huid);
        $this->assertSame(1, HallmarkRecord::where('inventory_item_id', $item->id)->count());
    }

    public function test_huid_without_a_hallmark_record_is_replaced_and_the_change_is_audited(): void
    {
        foreach (['ZZ99ZZ', 'LEGACY0001'] as $unbacked) {
            $item = $this->makePiece(['huid' => $unbacked]);
            $newHuid = 'N'.str_pad((string) $item->id, 5, '0', STR_PAD_LEFT);

            $this->post(route('hallmark.store'), $this->hallmarkPayload($item, ['huid' => $newHuid]))->assertSessionHasNoErrors();

            $this->assertSame($newHuid, $item->fresh()->huid);
            $this->assertTrue(ActivityLog::where('module', 'Hallmark')->where('action', 'create')
                ->where('description', 'like', "%replacing unrecorded HUID {$unbacked}%")->exists());
        }
    }

    public function test_same_huid_can_be_recorded_again_for_its_own_piece(): void
    {
        $item = $this->makePiece(['huid' => 'HM12AB']);

        $this->post(route('hallmark.store'), $this->hallmarkPayload($item))->assertSessionHasNoErrors();

        $this->assertSame(1, HallmarkRecord::where('inventory_item_id', $item->id)->count());
    }

    public function test_huid_is_required_when_verified_and_refused_while_dispatched(): void
    {
        $item = $this->makePiece();

        $this->post(route('hallmark.store'), $this->hallmarkPayload($item, ['huid' => null]))
            ->assertSessionHasErrors('huid');
        $this->post(route('hallmark.store'), $this->hallmarkPayload($item, ['status' => 'dispatched']))
            ->assertSessionHasErrors('huid');

        $this->post(route('hallmark.store'), $this->hallmarkPayload($item, ['status' => 'dispatched', 'huid' => null]))
            ->assertSessionHasNoErrors();
        $record = HallmarkRecord::where('inventory_item_id', $item->id)->sole();
        $this->assertNull($record->receipt_date);
        $this->assertNull($item->fresh()->huid);
    }

    public function test_future_dispatch_date_and_mismatched_purity_are_refused(): void
    {
        $item = $this->makePiece();

        $this->post(route('hallmark.store'), $this->hallmarkPayload($item, ['dispatch_date' => now()->addDays(2)->toDateString(), 'purity_verified' => '18K']))
            ->assertSessionHasErrors(['dispatch_date', 'purity_verified']);
    }

    public function test_today_in_india_is_accepted_as_dispatch_date_while_utc_is_still_on_the_day_before(): void
    {
        $item = $this->makePiece();
        $this->travelTo(Carbon::parse('2026-12-21 20:00:00', 'UTC'));

        $this->post(route('hallmark.store'), $this->hallmarkPayload($item, ['dispatch_date' => '2026-12-22']))
            ->assertSessionHasNoErrors();
        $this->post(route('hallmark.store'), $this->hallmarkPayload($item, ['dispatch_date' => '2026-12-23']))
            ->assertSessionHasErrors(['dispatch_date' => 'The dispatch date cannot be in the future.']);
    }

    public function test_sold_piece_is_refused(): void
    {
        $item = $this->makePiece(['status' => 'sold']);

        $this->post(route('hallmark.store'), $this->hallmarkPayload($item))->assertSessionHasErrors('inventory_item_id');

        $this->assertNull($item->fresh()->huid);
    }

    public function test_deleting_the_record_unlinks_its_huid_from_the_piece(): void
    {
        $item = $this->makePiece();
        $this->post(route('hallmark.store'), $this->hallmarkPayload($item))->assertSessionHasNoErrors();
        $record = HallmarkRecord::where('inventory_item_id', $item->id)->sole();

        $this->delete(route('hallmark.destroy', $record))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('hallmark_records', ['id' => $record->id]);
        $item->refresh();
        $this->assertNull($item->huid);
        $this->assertNull($item->hallmark_center);
        $this->assertAudited('Hallmark', 'delete');
    }

    public function test_deleting_a_record_leaves_a_different_huid_on_the_piece(): void
    {
        $item = $this->makePiece(['huid' => 'KEEP01']);
        $record = HallmarkRecord::create(['inventory_item_id' => $item->id, 'center_name' => 'X', 'dispatch_date' => now(), 'huid' => 'OTHER1', 'status' => 'received']);

        $this->delete(route('hallmark.destroy', $record))->assertSessionHasNoErrors();

        $this->assertSame('KEEP01', $item->fresh()->huid);
    }

    public function test_deleting_one_of_two_records_with_the_same_huid_keeps_it_on_the_piece(): void
    {
        $item = $this->makePiece();
        $this->post(route('hallmark.store'), $this->hallmarkPayload($item, ['status' => 'received']))->assertSessionHasNoErrors();
        $this->post(route('hallmark.store'), $this->hallmarkPayload($item))->assertSessionHasNoErrors();
        $received = HallmarkRecord::where('inventory_item_id', $item->id)->where('status', 'received')->sole();

        $this->delete(route('hallmark.destroy', $received))->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame('HM12AB', $item->huid);
        $this->assertSame('BIS Mumbai Assaying Center', $item->hallmark_center);
        $this->assertSame(1, HallmarkRecord::where('inventory_item_id', $item->id)->where('huid', 'HM12AB')->count());
    }

    public function test_record_of_a_sold_piece_cannot_be_deleted(): void
    {
        $item = $this->makePiece(['status' => 'sold', 'huid' => 'SOLD01']);
        $record = HallmarkRecord::create(['inventory_item_id' => $item->id, 'center_name' => 'X', 'dispatch_date' => now(), 'huid' => 'SOLD01', 'status' => 'verified']);

        $this->delete(route('hallmark.destroy', $record))->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('hallmark_records', ['id' => $record->id]);
        $this->assertSame('SOLD01', $item->fresh()->huid);
    }
}
