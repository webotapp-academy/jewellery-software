<?php

namespace App\Modules\Inventory\Tests\Feature;

use App\Modules\Inventory\Models\LabelPrintLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LabelPrintTest extends TestCase
{
    use InventoryTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInventory();
    }

    public function test_viewing_the_tag_sheet_writes_nothing(): void
    {
        $this->get(route('inventory.labels'))
            ->assertOk()
            ->assertSee(route('inventory.labels.print'));

        $this->assertSame(0, LabelPrintLog::count());
    }

    public function test_sheet_shows_only_the_requested_available_pieces(): void
    {
        $wanted = $this->makePiece();
        $sold = $this->makePiece(['status' => 'sold']);
        $other = $this->makePiece();

        $this->get(route('inventory.labels', ['ids' => [$wanted->id, $sold->id]]))
            ->assertOk()
            ->assertSee($wanted->barcode)
            ->assertDontSee($sold->barcode)
            ->assertDontSee($other->barcode);
    }

    public function test_ids_must_be_existing_piece_ids(): void
    {
        $this->get(route('inventory.labels', ['ids' => ['1 OR 1=1']]))->assertSessionHasErrors('ids.0');
        $this->get(route('inventory.labels', ['ids' => [999999]]))->assertSessionHasErrors('ids.0');
        $this->get(route('inventory.labels', ['ids' => 'all']))->assertSessionHasErrors('ids');
    }

    public function test_print_logs_one_tag_per_available_piece_and_audits_once(): void
    {
        $first = $this->makePiece();
        $second = $this->makePiece();
        $sold = $this->makePiece(['status' => 'sold']);

        $this->post(route('inventory.labels.print'), ['ids' => [$first->id, $second->id, $sold->id]])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$first->id, $second->id], LabelPrintLog::pluck('inventory_item_id')->all());
        $this->assertSame(0, LabelPrintLog::where('user_id', '!=', $this->admin->id)->count());
        $this->assertAudited('Labels', 'print');
    }

    public function test_print_needs_at_least_one_available_piece(): void
    {
        $this->post(route('inventory.labels.print'), [])->assertSessionHasErrors('ids');

        $sold = $this->makePiece(['status' => 'sold']);
        $this->post(route('inventory.labels.print'), ['ids' => [$sold->id]])->assertSessionHasErrors('ids');

        $this->assertSame(0, LabelPrintLog::count());
    }
}
