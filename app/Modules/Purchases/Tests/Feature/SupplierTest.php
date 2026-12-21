<?php

namespace App\Modules\Purchases\Tests\Feature;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Purchases\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_registers_a_supplier_with_the_next_code_and_a_normalised_gstin(): void
    {
        $this->from(route('purchases.index'))->post(route('suppliers.store'), [
            'name' => 'Rajkot Chains',
            'phone' => '9876543210',
            'gstin' => ' 24aabcr1234k1z5 ',
            'category' => 'manufacturer',
        ])->assertRedirect(route('purchases.index'))->assertSessionHasNoErrors();

        $supplier = Supplier::where('name', 'Rajkot Chains')->firstOrFail();
        $this->assertSame('SUP-'.str_pad((string) $supplier->id, 3, '0', STR_PAD_LEFT), $supplier->code);
        $this->assertSame('24AABCR1234K1Z5', $supplier->gstin);

        $log = ActivityLog::where('module', 'Suppliers')->where('action', 'create')->sole();
        $this->assertSame($supplier->id, $log->subject_id);
        $this->assertStringNotContainsString('9876543210', $log->description);
    }

    public function test_blank_credit_terms_keep_the_column_defaults(): void
    {
        $this->post(route('suppliers.store'), [
            'name' => 'No Terms Supplier',
            'category' => 'gold_supplier',
            'credit_days' => '',
            'credit_limit' => '',
        ])->assertSessionHasNoErrors();

        $supplier = Supplier::where('name', 'No Terms Supplier')->firstOrFail();
        $this->assertSame(30, (int) $supplier->credit_days);
        $this->assertEquals(0, $supplier->credit_limit);
    }

    public function test_code_steps_past_a_code_that_is_already_taken(): void
    {
        $nextCode = 'SUP-'.str_pad((string) (Supplier::max('id') + 1), 3, '0', STR_PAD_LEFT);
        Supplier::query()->firstOrFail()->update(['code' => $nextCode]);

        $this->post(route('suppliers.store'), ['name' => 'Raced Supplier', 'category' => 'gold_supplier'])
            ->assertSessionHasNoErrors();

        $this->assertNotSame($nextCode, Supplier::where('name', 'Raced Supplier')->firstOrFail()->code);
    }

    public function test_rejects_a_malformed_gstin_and_an_unknown_category(): void
    {
        $before = Supplier::count();

        $this->post(route('suppliers.store'), [
            'name' => 'Bad Data Supplier',
            'gstin' => '12345',
            'category' => 'smuggler',
        ])->assertSessionHasErrors(['gstin', 'category']);

        $this->assertSame($before, Supplier::count());
    }

    public function test_rejects_a_gstin_that_another_supplier_already_has(): void
    {
        $taken = Supplier::whereNotNull('gstin')->firstOrFail()->gstin;

        $this->post(route('suppliers.store'), ['name' => 'Copycat', 'gstin' => strtolower($taken), 'category' => 'gold_supplier'])
            ->assertSessionHasErrors(['gstin' => 'A supplier with this GSTIN is already registered.']);
    }

    public function test_deleting_a_supplier_with_bills_and_orders_is_blocked_with_a_reason(): void
    {
        $supplier = Supplier::has('purchaseInvoices')->has('purchaseOrders')->firstOrFail();

        $this->from(route('purchases.index'))
            ->delete(route('suppliers.destroy', $supplier))
            ->assertRedirect(route('purchases.index'))
            ->assertSessionHasErrors('delete');

        $message = session('errors')->first('delete');
        $this->assertStringContainsString("Can't delete {$supplier->name}", $message);
        $this->assertStringContainsString('purchase bill(s)', $message);
        $this->assertStringContainsString('purchase order(s)', $message);
        $this->assertModelExists($supplier);
        $this->assertSame(0, ActivityLog::where('module', 'Suppliers')->where('action', 'delete')->count());
    }

    public function test_deleting_a_supplier_that_products_come_from_is_blocked(): void
    {
        $supplier = Supplier::create(['code' => 'SUP-PROD', 'name' => 'Product Source', 'category' => 'manufacturer']);
        Product::query()->firstOrFail()->update(['supplier_id' => $supplier->id]);

        $this->delete(route('suppliers.destroy', $supplier))->assertSessionHasErrors('delete');

        $this->assertStringContainsString('1 product(s)', session('errors')->first('delete'));
        $this->assertModelExists($supplier);
    }

    public function test_a_supplier_without_history_is_deleted_and_logged(): void
    {
        $supplier = Supplier::create(['code' => 'SUP-NEW', 'name' => 'Short Lived', 'category' => 'gold_supplier']);

        $this->delete(route('suppliers.destroy', $supplier))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertModelMissing($supplier);
        $this->assertSame(1, ActivityLog::where('module', 'Suppliers')->where('action', 'delete')->count());
    }

    public function test_with_enforcement_on_an_accountant_can_register_but_not_delete_suppliers(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
        $accountant = User::factory()->create(['role' => 'accountant', 'is_active' => true]);
        $supplier = Supplier::create(['code' => 'SUP-ACC', 'name' => 'Accountant Visible', 'category' => 'gold_supplier']);

        $html = $this->actingAs($accountant)->get(route('purchases.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('suppliers.destroy', $supplier), $html);
        $this->assertStringContainsString(route('suppliers.store'), $html);

        $this->actingAs($accountant)->delete(route('suppliers.destroy', $supplier))->assertForbidden();
        $this->assertModelExists($supplier);
    }
}
