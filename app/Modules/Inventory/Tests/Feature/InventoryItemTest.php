<?php

namespace App\Modules\Inventory\Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Inventory\Models\DiamondStone;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryItemTest extends TestCase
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
    private function piecePayload(array $overrides = []): array
    {
        return $overrides + [
            'product_id' => Product::where('purity', '22K')->firstOrFail()->id,
            'branch_id' => $this->headOffice->id,
            'counter_id' => $this->counterIn($this->headOffice)->id,
            'gross_weight' => 12.5,
            'stone_weight' => 1.25,
        ];
    }

    public function test_piece_is_registered_with_codes_one_stock_in_movement_and_an_audit_entry(): void
    {
        $nextNumber = str_pad((string) ((int) InventoryItem::max('id') + 1), 5, '0', STR_PAD_LEFT);

        $this->post(route('inventory.store'), $this->piecePayload(['huid' => 'ab12cd']))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $item = InventoryItem::where('item_code', 'JW-'.$nextNumber)->firstOrFail();
        $this->assertSame('8901000'.$nextNumber, $item->barcode);
        $this->assertEquals(11.25, (float) $item->net_weight);
        $this->assertSame('22K', $item->purity);
        $this->assertSame('AB12CD', $item->huid);
        $this->assertSame(1, StockMovement::where('inventory_item_id', $item->id)->where('type', 'stock_in')->count());
        $this->assertAudited('Inventory', 'create');
    }

    public function test_code_already_taken_by_a_row_outside_the_sequence_is_skipped(): void
    {
        $taken = str_pad((string) ((int) InventoryItem::max('id') + 2), 5, '0', STR_PAD_LEFT);
        $this->makePiece(['item_code' => 'JW-'.$taken]);

        $this->post(route('inventory.store'), $this->piecePayload())->assertSessionHasNoErrors();

        $next = str_pad((string) ((int) $taken + 1), 5, '0', STR_PAD_LEFT);
        $this->assertDatabaseHas('inventory_items', ['item_code' => 'JW-'.$next, 'barcode' => '8901000'.$next]);
    }

    public function test_stone_weight_above_gross_weight_is_refused(): void
    {
        $this->post(route('inventory.store'), $this->piecePayload(['gross_weight' => 5, 'stone_weight' => 6]))
            ->assertSessionHasErrors('stone_weight');
    }

    public function test_counter_must_belong_to_the_branch(): void
    {
        $this->post(route('inventory.store'), $this->piecePayload(['counter_id' => $this->counterIn($this->otherBranch)->id]))
            ->assertSessionHasErrors(['counter_id' => 'That counter is not in the selected branch.']);
    }

    public function test_purity_must_match_the_product_when_given(): void
    {
        $this->post(route('inventory.store'), $this->piecePayload(['purity' => '18K']))
            ->assertSessionHasErrors('purity');

        $this->post(route('inventory.store'), $this->piecePayload(['purity' => '22K']))
            ->assertSessionHasNoErrors();
    }

    public function test_huid_must_be_six_characters_and_unused(): void
    {
        $this->post(route('inventory.store'), $this->piecePayload(['huid' => 'AB12']))
            ->assertSessionHasErrors('huid');

        $this->makePiece(['huid' => 'ZZ99ZZ']);

        $this->post(route('inventory.store'), $this->piecePayload(['huid' => 'zz99zz']))
            ->assertSessionHasErrors(['huid' => 'This HUID is already linked to another piece.']);
    }

    public function test_inactive_product_and_branch_are_refused(): void
    {
        $product = Product::where('purity', '22K')->firstOrFail();
        $product->update(['status' => 'inactive']);
        $this->otherBranch->update(['is_active' => false]);

        $this->post(route('inventory.store'), $this->piecePayload(['product_id' => $product->id, 'branch_id' => $this->otherBranch->id, 'counter_id' => null]))
            ->assertSessionHasErrors(['product_id', 'branch_id']);
    }

    public function test_sold_piece_cannot_be_deleted(): void
    {
        $item = $this->makePiece(['status' => 'sold']);

        $this->delete(route('inventory.destroy', $item))->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('inventory_items', ['id' => $item->id]);
    }

    public function test_piece_on_an_invoice_line_cannot_be_deleted(): void
    {
        $item = $this->makePiece();
        InvoiceItem::create([
            'invoice_id' => Invoice::firstOrFail()->id,
            'inventory_item_id' => $item->id,
            'product_name' => 'Test',
            'metal_type' => 'Gold',
            'purity' => '22K',
        ]);

        $this->delete(route('inventory.destroy', $item))
            ->assertSessionHasErrors(['delete' => "Can't delete piece {$item->item_code} (10.000g): it still has 1 invoice line(s)."]);
    }

    public function test_piece_with_a_set_stone_or_stock_history_cannot_be_deleted(): void
    {
        $withStone = $this->makePiece();
        DiamondStone::create(['stone_code' => 'STN-T1', 'carat_weight' => 0.5, 'inventory_item_id' => $withStone->id, 'status' => 'set_in_jewellery']);

        $adjusted = $this->makePiece();
        StockAdjustment::create(['adjustment_no' => 'ADJ-T1', 'branch_id' => $adjusted->branch_id, 'inventory_item_id' => $adjusted->id, 'type' => 'verification', 'reason' => 'Audit', 'requested_by' => $this->admin->id]);

        $this->delete(route('inventory.destroy', $withStone))->assertSessionHasErrors('delete');
        $this->delete(route('inventory.destroy', $adjusted))->assertSessionHasErrors('delete');

        $this->assertSame(2, InventoryItem::whereIn('id', [$withStone->id, $adjusted->id])->count());
    }

    public function test_piece_registered_by_mistake_is_deleted_and_audited(): void
    {
        $item = $this->makePiece();

        $this->delete(route('inventory.destroy', $item))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('inventory_items', ['id' => $item->id]);
        $this->assertAudited('Inventory', 'delete');
    }

    public function test_delete_button_is_shown_only_for_pieces_the_delete_guard_allows(): void
    {
        $sold = $this->makePiece(['status' => 'sold']);
        $billed = $this->makePiece();
        InvoiceItem::create(['invoice_id' => Invoice::firstOrFail()->id, 'inventory_item_id' => $billed->id, 'product_name' => 'Test', 'metal_type' => 'Gold', 'purity' => '22K']);
        $lost = $this->makePiece(['status' => 'lost']);
        StockAdjustment::create(['adjustment_no' => 'ADJ-T2', 'branch_id' => $lost->branch_id, 'inventory_item_id' => $lost->id, 'type' => 'lost', 'reason' => 'Missing', 'requested_by' => $this->admin->id]);
        $unused = $this->makePiece();

        foreach ([$sold, $billed, $lost] as $blocked) {
            $this->get(route('inventory.index', ['search' => $blocked->barcode]))
                ->assertOk()
                ->assertSee($blocked->item_code)
                ->assertDontSee('action="'.route('inventory.destroy', $blocked).'"', false);
        }

        $this->get(route('inventory.index', ['search' => $unused->barcode]))
            ->assertOk()
            ->assertSee('action="'.route('inventory.destroy', $unused).'"', false);
    }
}
