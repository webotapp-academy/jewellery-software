<?php

namespace Tests\Feature;

use App\Modules\Billing\Support\JewelleryPriceCalculator;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\Inventory\Models\DiamondStone;
use App\Modules\Inventory\Models\HallmarkRecord;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\Product;
use App\Modules\OldGold\Models\OldGoldPurchase;
use App\Modules\Purchases\Models\PurchaseInvoice;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Rates\Models\MetalRate;
use App\Modules\Schemes\Models\GoldScheme;
use App\Modules\Workshop\Models\CustomOrder;
use App\Modules\Workshop\Models\ManufacturingOrder;
use App\Modules\Workshop\Models\RepairJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JewelleryErpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_jewellery_price_calculator_matches_example_and_gst_rules(): void
    {
        $calc = new JewelleryPriceCalculator;

        // Example from todo.txt: 10g @ ₹10,000/g + ₹10,000 making + ₹5,000 stone = ₹1,15,000 + 3% GST = ₹1,18,450
        $res = $calc->calculateInvoice([[
            'gross_weight' => 10,
            'stone_weight' => 0,
            'metal_rate' => 10000,
            'making_charge_type' => 'fixed',
            'making_charge_rate' => 10000,
            'stone_charge' => 5000,
            'gst_rate' => 3,
        ]]);

        $this->assertEquals(115000.00, $res['subtotal']);
        $this->assertEquals(1725.00, $res['cgst_amount']);
        $this->assertEquals(1725.00, $res['sgst_amount']);
        $this->assertEquals(118450.00, $res['grand_total']);
    }

    public function test_old_gold_valuation_calculator(): void
    {
        $calc = new JewelleryPriceCalculator;
        $res = $calc->calculateOldGold([
            'gross_weight' => 10.5,
            'stone_weight' => 0.5,
            'purity_pct' => 91.6,
            'deduction_pct' => 2.0,
            'melting_loss_pct' => 1.0,
            'applied_rate' => 8000,
        ]);

        $this->assertEquals(10.0, $res['net_weight']);
        $this->assertEquals(9.16, $res['fine_gold_weight']);
        $this->assertGreaterThan(70000, $res['valuation_amount']);
    }

    public function test_all_modules_load_for_authenticated_admin(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);

        $routes = [
            '/',
            '/rates',
            '/products',
            '/inventory',
            '/inventory/labels',
            '/stones-hallmark',
            '/pos',
            '/invoices',
            '/customers',
            '/old-gold',
            '/purchases',
            '/workshop',
            '/schemes',
            '/finance',
            '/staff',
            '/branches',
            '/security',
            '/reports',
        ];

        foreach ($routes as $uri) {
            $response = $this->get($uri);
            $response->assertStatus(200, "Failed on route: {$uri}");
        }
    }

    public function test_pos_checkout_creates_invoice_and_marks_item_sold(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);

        $item = InventoryItem::with('product')->where('status', 'available')->firstOrFail();
        $customer = Customer::firstOrFail();
        $branch = Branch::firstOrFail();

        $response = $this->post(route('pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'invoice_type' => 'sale',
            'gst_type' => 'intra',
            'payment_method' => 'cash',
            'paid_amount' => 100000,
            'items' => [[
                'inventory_item_id' => $item->id,
                'product_name' => $item->product->name,
                'metal_type' => $item->product->metal_type,
                'purity' => $item->purity,
                'gross_weight' => $item->gross_weight,
                'stone_weight' => $item->stone_weight,
                'net_weight' => $item->net_weight,
                'metal_rate' => 7200,
                'making_charge_type' => 'per_gram',
                'making_charge_rate' => 600,
                'wastage_pct' => 2,
                'stone_charge' => 0,
                'diamond_charge' => 0,
                'hallmark_charge' => 45,
                'other_charge' => 0,
                'discount' => 0,
                'gst_rate' => 3,
            ]],
        ]);

        $response->assertRedirect();
        $this->assertEquals('sold', $item->fresh()->status);
    }

    public function test_guests_cannot_access_any_protected_module(): void
    {
        $routes = [
            '/', '/rates', '/products', '/inventory', '/inventory/labels',
            '/stones-hallmark', '/pos', '/invoices', '/customers', '/old-gold',
            '/purchases', '/workshop', '/schemes', '/finance', '/staff',
            '/branches', '/security', '/reports',
        ];

        foreach ($routes as $uri) {
            $this->get($uri)->assertRedirect('/login');
        }

        $this->post('/pos/checkout', [])->assertRedirect('/login');
        $this->post('/quick-login', ['email' => 'admin@jewelerp.in'])->assertStatus(404);
    }

    public function test_login_requires_valid_password_and_active_account(): void
    {
        $this->post('/login', [
            'email' => 'admin@jewelerp.in',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $admin->update(['is_active' => false]);

        $this->post('/login', [
            'email' => 'admin@jewelerp.in',
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $admin->update(['is_active' => true]);

        $this->post('/login', [
            'email' => 'admin@jewelerp.in',
            'password' => 'password',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_rates_sync_endpoint(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);

        Http::preventStrayRequests();
        Http::fake(['*' => Http::response([], 500)]);

        $before = MetalRate::latestRate('Gold', '24K');

        $this->post(route('rates.sync'))->assertRedirect()->assertSessionHasErrors('api');
        $this->assertEqualsWithDelta($before, MetalRate::latestRate('Gold', '24K'), 0.001);
    }

    public function test_rate_deletion(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);

        $rate = MetalRate::firstOrFail();
        $rateId = $rate->id;

        $response = $this->delete(route('rates.destroy', $rate));
        $response->assertRedirect();
        $this->assertDatabaseMissing('metal_rates', ['id' => $rateId]);
    }

    public function test_product_deletion(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);

        // A product that still has stock pieces keeps its history.
        $product = Product::firstOrFail();
        $this->delete(route('products.destroy', $product))->assertRedirect()->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('products', ['id' => $product->id]);

        $unused = Product::create([
            'sku' => 'SKU-DEL-1',
            'name' => 'Unused',
            'category_id' => $product->category_id,
            'product_type' => 'Ring',
            'metal_type' => 'Gold',
            'purity' => '22K',
            'making_charge_type' => 'per_gram',
            'making_charge_value' => 0,
        ]);
        $this->delete(route('products.destroy', $unused))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('products', ['id' => $unused->id]);
    }

    public function test_inventory_item_deletion(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);

        $item = InventoryItem::firstOrFail();
        $itemId = $item->id;

        $response = $this->delete(route('inventory.destroy', $item));
        $response->assertRedirect();
        $this->assertDatabaseMissing('inventory_items', ['id' => $itemId]);
    }

    public function test_inventory_item_creation_with_empty_optional_fields(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);

        $product = Product::firstOrFail();
        $branch = Branch::firstOrFail();

        $response = $this->post(route('inventory.store'), [
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'gross_weight' => 222,
            'purity' => '22K',
            'purchase_cost' => null,
            'stone_weight' => null,
            'diamond_weight' => null,
            'huid' => null,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('inventory_items', [
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'gross_weight' => 222,
            'purchase_cost' => 0,
            'status' => 'available',
        ]);
    }

    public function test_settings_page_and_business_name_update(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);

        $getRes = $this->get('/settings');
        $getRes->assertStatus(200);

        $postRes = $this->post('/settings', [
            'business_name' => 'Royal Heritage Jewellers',
            'tagline' => 'Handcrafted Elegance Since 1985',
            'phone' => '+91 98765 43210',
            'gstin' => '27AABCR9999Z1Z5',
            'address' => '45 Jewellers Lane, Mumbai',
        ]);

        $postRes->assertRedirect();
        $this->assertEquals('Royal Heritage Jewellers', Setting::get('business_name'));

        $dashRes = $this->get('/');
        $dashRes->assertSee('Royal Heritage Jewellers');
    }

    public function test_all_roles_have_admin_access(): void
    {
        $sales = User::where('role', 'salesperson')->firstOrFail();
        $this->assertTrue($sales->hasRole('admin'));
        $this->assertTrue($sales->hasRole('manager'));
        $this->assertTrue($sales->hasRole(['admin', 'manager']));

        $this->actingAs($sales);
        $res = $this->get('/security');
        $res->assertStatus(200);

        $resSettings = $this->get('/settings');
        $resSettings->assertStatus(200);
    }

    public function test_delete_operations_across_all_modules(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);

        // Delete Customer
        $customer = Customer::create([
            'customer_code' => 'TEST-CUST',
            'name' => 'Delete Me Customer',
            'phone' => '9999900000',
            'group_tier' => 'standard',
        ]);
        $this->delete(route('crm.customers.destroy', $customer))->assertRedirect();
        $this->assertDatabaseMissing('customers', ['id' => $customer->id]);

        // Delete Old Gold Purchase
        $branch = Branch::firstOrFail();
        $og = OldGoldPurchase::create([
            'receipt_no' => 'OG-DEL-1',
            'branch_id' => $branch->id,
            'item_description' => 'Scrap Gold Ring',
            'gross_weight' => 5.0,
            'net_weight' => 5.0,
            'tested_purity' => '22K',
            'purity_pct' => 91.6,
            'fine_gold_weight' => 4.58,
            'applied_rate' => 7500,
            'valuation_amount' => 34350,
            'settlement_type' => 'cash',
            'customer_declaration' => true,
            'status' => 'pending_approval',
        ]);
        $this->delete(route('old_gold.destroy', $og))->assertRedirect();
        $this->assertDatabaseMissing('old_gold_purchases', ['id' => $og->id]);

        // Delete Gold Scheme
        $scheme = GoldScheme::create([
            'scheme_no' => 'SCH-DEL-1',
            'branch_id' => $branch->id,
            'customer_id' => Customer::first()->id,
            'scheme_name' => 'Test Scheme',
            'monthly_amount' => 1000,
            'duration_months' => 6,
            'bonus_amount' => 1000,
            'total_paid' => 0,
            'start_date' => now(),
            'maturity_date' => now()->addMonths(6),
            'status' => 'active',
        ]);
        $this->delete(route('schemes.destroy', $scheme))->assertRedirect();
        $this->assertDatabaseMissing('gold_schemes', ['id' => $scheme->id]);

        // Delete Diamond Stone
        $stone = DiamondStone::create([
            'stone_code' => 'STN-TEST-1',
            'stone_type' => 'Diamond',
            'carat_weight' => 0.5,
            'cost_price' => 20000,
            'selling_price' => 30000,
            'status' => 'available',
        ]);
        $this->delete(route('stones.destroy', $stone))->assertRedirect();
        $this->assertDatabaseMissing('diamond_stones', ['id' => $stone->id]);

        // Delete Hallmark Record
        $item = InventoryItem::first();
        $hallmark = HallmarkRecord::create([
            'inventory_item_id' => $item->id,
            'center_name' => 'Test Center',
            'dispatch_date' => now(),
            'status' => 'dispatched',
        ]);
        $this->delete(route('hallmark.destroy', $hallmark))->assertRedirect();
        $this->assertDatabaseMissing('hallmark_records', ['id' => $hallmark->id]);

        // Delete Supplier and Purchase Invoice
        $supplier = Supplier::create([
            'name' => 'Delete Me Supplier',
            'code' => 'SUP-TEST-1',
            'category' => 'gold_supplier',
        ]);
        $pi = PurchaseInvoice::create([
            'bill_no' => 'PUR-TEST-1',
            'supplier_id' => $supplier->id,
            'branch_id' => $branch->id,
            'bill_date' => now(),
            'metal_type' => 'Gold',
            'purity' => '22K',
            'metal_weight' => 50,
            'total_amount' => 350000,
            'paid_amount' => 0,
            'status' => 'unpaid',
        ]);
        $this->delete(route('purchases.destroy', $pi))->assertRedirect();
        $this->assertDatabaseMissing('purchase_invoices', ['id' => $pi->id]);
        $this->delete(route('suppliers.destroy', $supplier))->assertRedirect();
        $this->assertDatabaseMissing('suppliers', ['id' => $supplier->id]);

        // Delete Workshop Orders
        $mfg = ManufacturingOrder::create([
            'job_no' => 'MFG-TEST-1',
            'branch_id' => $branch->id,
            'design_name' => 'Kada',
            'metal_type' => 'Gold',
            'purity' => '22K',
            'issued_weight' => 25.0,
            'stage' => 'metal_issued',
            'status' => 'in_progress',
        ]);
        $this->delete(route('workshop.mfg.destroy', $mfg))->assertRedirect();
        $this->assertDatabaseMissing('manufacturing_orders', ['id' => $mfg->id]);

        $custom = CustomOrder::create([
            'order_no' => 'ORD-TEST-1',
            'branch_id' => $branch->id,
            'customer_id' => Customer::first()->id,
            'title' => 'Custom Necklace',
            'metal_type' => 'Gold',
            'purity' => '22K',
            'estimated_weight' => 30.0,
            'estimated_amount' => 240000,
            'status' => 'pending_approval',
        ]);
        $this->delete(route('workshop.custom.destroy', $custom))->assertRedirect();
        $this->assertDatabaseMissing('custom_orders', ['id' => $custom->id]);

        $repair = RepairJob::create([
            'job_no' => 'REP-TEST-1',
            'branch_id' => $branch->id,
            'customer_id' => Customer::first()->id,
            'item_description' => 'Chain Soldering',
            'receiving_weight' => 12.0,
            'repair_charges' => 500,
            'status' => 'received',
        ]);
        $this->delete(route('workshop.repair.destroy', $repair))->assertRedirect();
        $this->assertDatabaseMissing('repair_jobs', ['id' => $repair->id]);

        // Delete Staff
        $staff = User::create([
            'branch_id' => $branch->id,
            'name' => 'Temporary Staff',
            'email' => 'tempstaff@test.com',
            'password' => Hash::make('secret'),
            'role' => 'salesperson',
            'employee_code' => 'EMP-999',
        ]);
        $this->delete(route('admin.staff.destroy', $staff))->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $staff->id]);
    }

    public function test_live_metal_rates_sync_domestic_rates(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);

        Http::preventStrayRequests();
        Http::fake([
            'groww.in/gold-rates/*' => Http::response('<script id="__NEXT_DATA__" type="application/json">'.json_encode(['props' => ['pageProps' => ['goldRateData' => ['physicalGoldRate' => ['guwahati' => ['price' => ['TWENTY_FOUR' => 13000, 'TWENTY_TWO' => 11917.1, 'EIGHTEEN' => 9750]]]]]]]).'</script>'),
            '*' => Http::response([], 500),
        ]);

        $before = MetalRate::latestRate('Gold', '24K');

        $this->post(route('rates.sync'), ['city' => 'guwahati'])->assertRedirect()->assertSessionHas('info');

        // A jump of more than 10% over the last approved rate is held for approval, not published.
        $this->assertEqualsWithDelta($before, MetalRate::latestRate('Gold', '24K'), 0.001);
        $this->assertDatabaseHas('metal_rates', ['metal_type' => 'Gold', 'purity' => '24K', 'status' => 'pending', 'rate_per_gram' => 13000]);
    }

    public function test_crm_birthday_and_anniversary_campaign_timing_windows(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);

        // Create a customer with birthday in 3 days and anniversary in 20 days
        $cust = Customer::create([
            'customer_code' => 'CUST-BDAY',
            'name' => 'Kavita Verma',
            'phone' => '9811122334',
            'dob' => now()->addDays(3)->subYears(28),
            'anniversary' => now()->addDays(20)->subYears(4),
            'group_tier' => 'vip',
        ]);

        // Test CRM page filters: 7 days window
        $res = $this->get('/customers?window=7days');
        $res->assertStatus(200);
        $res->assertSee('Kavita Verma');

        // Test Launching Campaign targeted to Birthday in Next 7 Days
        $campRes = $this->post(route('crm.campaigns.store'), [
            'title' => 'Special 7-Day Birthday Blast',
            'channel' => 'whatsapp',
            'occasion' => 'birthday',
            'target_group' => 'birthday_7days',
            'message' => 'Happy Birthday from our showroom!',
        ]);
        $campRes->assertRedirect();
        $this->assertDatabaseHas('marketing_campaigns', [
            'title' => 'Special 7-Day Birthday Blast',
            'target_group' => 'birthday_7days',
            'channel' => 'whatsapp',
        ]);

        // Test Direct Greeting
        $directRes = $this->post(route('crm.campaigns.direct'), [
            'customer_id' => $cust->id,
            'occasion' => 'birthday',
            'channel' => 'whatsapp',
            'message' => 'Happy Birthday Kavita!',
        ]);
        $directRes->assertRedirect();
    }
}
