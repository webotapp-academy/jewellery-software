<?php

namespace App\Modules\Inventory\Tests\Feature;

use App\Modules\Crm\Models\Customer;
use App\Modules\Crm\Models\CustomerWishlist;
use App\Modules\Inventory\Models\Category;
use App\Modules\Inventory\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductTest extends TestCase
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
    private function productPayload(array $overrides = []): array
    {
        return $overrides + [
            'sku' => 'sku-test-01',
            'name' => 'Test Ring',
            'category_id' => Category::firstOrFail()->id,
            'product_type' => 'Ring',
            'metal_type' => 'Gold',
            'purity' => '18K',
            'making_charge_type' => 'per_gram',
            'making_charge_value' => 500,
            'wastage_pct' => 2,
        ];
    }

    public function test_product_is_created_with_server_set_status_and_audited(): void
    {
        $this->post(route('products.store'), $this->productPayload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['sku' => 'SKU-TEST-01', 'purity' => '18K', 'status' => 'active', 'gst_rate' => 3]);
        $this->assertAudited('Products', 'create');
    }

    public function test_metal_and_purity_must_be_known_and_belong_together(): void
    {
        $this->post(route('products.store'), $this->productPayload(['metal_type' => 'Copper']))
            ->assertSessionHasErrors('metal_type');

        $this->post(route('products.store'), $this->productPayload(['purity' => '23K']))
            ->assertSessionHasErrors('purity');

        $this->post(route('products.store'), $this->productPayload(['metal_type' => 'Silver', 'purity' => '22K']))
            ->assertSessionHasErrors('purity');

        $this->assertDatabaseMissing('products', ['sku' => 'SKU-TEST-01']);
    }

    public function test_percentage_making_charge_and_wastage_are_capped_at_100(): void
    {
        $this->post(route('products.store'), $this->productPayload(['making_charge_type' => 'percentage', 'making_charge_value' => 120, 'wastage_pct' => 101]))
            ->assertSessionHasErrors(['making_charge_value', 'wastage_pct']);
    }

    public function test_duplicate_sku_is_refused_regardless_of_case(): void
    {
        $existing = Product::firstOrFail();

        $this->post(route('products.store'), $this->productPayload(['sku' => strtolower($existing->sku)]))
            ->assertSessionHasErrors('sku');
    }

    public function test_product_with_pieces_cannot_be_deleted(): void
    {
        $product = Product::has('inventoryItems')->firstOrFail();

        $this->delete(route('products.destroy', $product))
            ->assertRedirect()
            ->assertSessionHasErrors(['delete' => "Can't delete product {$product->sku} ({$product->name}): it still has 1 inventory piece(s)."]);

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertSame(1, $product->inventoryItems()->count());
    }

    public function test_product_on_a_customer_wishlist_cannot_be_deleted(): void
    {
        $product = Product::create($this->productPayload(['sku' => 'SKU-WISH', 'making_charge_value' => 0, 'status' => 'active']));
        CustomerWishlist::create(['customer_id' => Customer::firstOrFail()->id, 'product_id' => $product->id]);

        $this->delete(route('products.destroy', $product))->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_unused_product_is_deleted_and_audited(): void
    {
        $product = Product::create($this->productPayload(['sku' => 'SKU-UNUSED', 'status' => 'active']));

        $this->delete(route('products.destroy', $product))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertAudited('Products', 'delete');
    }

    public function test_delete_button_is_shown_only_for_products_without_pieces_or_wishlists(): void
    {
        $withPieces = Product::has('inventoryItems')->firstOrFail();
        $unused = Product::create($this->productPayload(['sku' => 'SKU-UNUSED', 'status' => 'active']));

        $this->get(route('products.index', ['search' => $withPieces->sku]))
            ->assertOk()
            ->assertSee($withPieces->sku)
            ->assertDontSee('action="'.route('products.destroy', $withPieces).'"', false);

        $this->get(route('products.index', ['search' => $unused->sku]))
            ->assertOk()
            ->assertSee('action="'.route('products.destroy', $unused).'"', false);
    }
}
