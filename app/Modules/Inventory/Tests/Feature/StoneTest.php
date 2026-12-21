<?php

namespace App\Modules\Inventory\Tests\Feature;

use App\Modules\Inventory\Models\DiamondStone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoneTest extends TestCase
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
    private function stonePayload(array $overrides = []): array
    {
        return $overrides + [
            'stone_type' => 'Diamond',
            'shape' => 'Round',
            'carat_weight' => 0.52,
            'certificate_no' => 'igi-1001',
            'certification_lab' => 'igi',
            'cost_price' => 40000,
            'selling_price' => 52000,
        ];
    }

    public function test_stone_is_added_in_stock_with_a_code_and_audited(): void
    {
        $this->post(route('stones.store'), $this->stonePayload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $stone = DiamondStone::where('certificate_no', 'IGI-1001')->sole();
        $this->assertStringStartsWith('STN-', $stone->stone_code);
        $this->assertSame('in_stock', $stone->status);
        $this->assertSame('IGI', $stone->certification_lab);
        $this->assertAudited('Stones', 'create');
    }

    public function test_unknown_type_and_selling_below_cost_are_refused(): void
    {
        $this->post(route('stones.store'), $this->stonePayload(['stone_type' => 'Glass', 'selling_price' => 1000]))
            ->assertSessionHasErrors(['stone_type', 'selling_price']);

        $this->assertSame(0, DiamondStone::where('certificate_no', 'IGI-1001')->count());
    }

    public function test_same_certificate_from_the_same_lab_is_refused(): void
    {
        $this->post(route('stones.store'), $this->stonePayload())->assertSessionHasNoErrors();
        $this->post(route('stones.store'), $this->stonePayload())->assertSessionHasErrors('certificate_no');
        $this->post(route('stones.store'), $this->stonePayload(['certification_lab' => 'GIA']))->assertSessionHasNoErrors();

        $this->assertSame(2, DiamondStone::where('certificate_no', 'IGI-1001')->count());
    }

    public function test_stone_set_in_jewellery_cannot_be_deleted(): void
    {
        $stone = DiamondStone::where('status', 'set_in_jewellery')->firstOrFail();

        $this->delete(route('stones.destroy', $stone))->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('diamond_stones', ['id' => $stone->id]);
    }

    public function test_sold_stone_cannot_be_deleted(): void
    {
        $stone = DiamondStone::create(['stone_code' => 'STN-SOLD', 'carat_weight' => 0.3, 'status' => 'sold']);

        $this->delete(route('stones.destroy', $stone))->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('diamond_stones', ['id' => $stone->id]);
    }

    public function test_loose_stone_is_deleted_and_audited(): void
    {
        $stone = DiamondStone::where('status', 'in_stock')->whereNull('inventory_item_id')->firstOrFail();

        $this->delete(route('stones.destroy', $stone))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('diamond_stones', ['id' => $stone->id]);
        $this->assertAudited('Stones', 'delete');
    }
}
