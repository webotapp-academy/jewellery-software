<?php

namespace App\Modules\Billing\Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceTaxLabelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_uniform_gst_rate_is_printed_with_the_split_percentage(): void
    {
        $html = $this->checkoutAndView([3, 3], 'intra');

        $this->assertStringContainsString('CGST (1.5%)', $html);
        $this->assertStringContainsString('SGST (1.5%)', $html);
    }

    public function test_mixed_gst_rates_print_amounts_without_a_misleading_percentage(): void
    {
        $html = $this->checkoutAndView([3, 5], 'intra');

        $this->assertStringContainsString('CGST:', $html);
        $this->assertStringNotContainsString('CGST (', $html);
    }

    public function test_igst_label_uses_the_full_rate(): void
    {
        $html = $this->checkoutAndView([5], 'inter');

        $this->assertStringContainsString('IGST (5%)', $html);
    }

    /**
     * @param  array<int, float|int>  $gstRates
     */
    private function checkoutAndView(array $gstRates, string $gstType): string
    {
        $items = array_map(fn ($rate) => [
            'product_name' => 'Test piece',
            'gross_weight' => 1,
            'metal_rate' => 1000,
            'making_charge_type' => 'fixed',
            'making_charge_rate' => 0,
            'gst_rate' => $rate,
        ], $gstRates);

        $this->post(route('pos.store'), [
            'branch_id' => Branch::firstOrFail()->id,
            'invoice_type' => 'sale',
            'gst_type' => $gstType,
            'payment_method' => 'cash',
            'paid_amount' => 0,
            'items' => $items,
        ])->assertRedirect();

        return $this->get(route('pos.invoice', Invoice::latest('id')->firstOrFail()))->assertOk()->getContent();
    }
}
