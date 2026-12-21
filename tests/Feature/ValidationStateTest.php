<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\Product;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ValidationStateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_failed_submit_marks_the_field_invalid_and_keeps_typed_values(): void
    {
        $html = $this->from(route('inventory.index'))
            ->followingRedirects()
            ->post(route('inventory.store'), [
                '_form' => 'inventory.store',
                'product_id' => Product::firstOrFail()->id,
                'branch_id' => Branch::firstOrFail()->id,
                'huid' => 'AB12CD',
            ])
            ->assertOk()
            ->getContent();

        $xpath = $this->parse($html);

        $gross = $xpath->query('//input[@id="item-gross"]')->item(0);
        $this->assertSame('true', $gross->getAttribute('aria-invalid'));
        $this->assertSame('item-gross-error', $gross->getAttribute('aria-describedby'));
        $this->assertStringContainsString('gross weight', strtolower($xpath->query('//*[@id="item-gross-error"]')->item(0)->textContent));

        $this->assertSame('AB12CD', $xpath->query('//input[@id="item-huid"]')->item(0)->getAttribute('value'));
        $this->assertSame(1, $xpath->query('//*[@role="alert"]')->length);
    }

    public function test_errors_and_old_input_stay_on_the_form_that_was_submitted(): void
    {
        // The voucher and expense forms on /finance both have an "amount" field.
        $html = $this->from(route('finance.index'))
            ->followingRedirects()
            ->post(route('finance.expenses.store'), [
                '_form' => 'finance.expenses.store',
                'branch_id' => Branch::firstOrFail()->id,
                'amount' => '0.5',
            ])
            ->assertOk()
            ->getContent();

        $xpath = $this->parse($html);
        $expenseAmount = $xpath->query('//input[@id="expense-amount"]')->item(0);
        $voucherAmount = $xpath->query('//input[@id="voucher-amount"]')->item(0);

        $this->assertSame('true', $expenseAmount->getAttribute('aria-invalid'));
        $this->assertSame('0.5', $expenseAmount->getAttribute('value'));
        $this->assertFalse($voucherAmount->hasAttribute('aria-invalid'));
        $this->assertNotSame('0.5', $voucherAmount->getAttribute('value'));
        $this->assertSame(0, $xpath->query('//*[@id="voucher-amount-error"]')->length);
    }

    public function test_untouched_page_has_no_invalid_fields(): void
    {
        $xpath = $this->parse($this->get(route('inventory.index'))->getContent());

        $this->assertSame(0, $xpath->query('//*[@aria-invalid]')->length);
        $this->assertSame(0, $xpath->query('//*[@role="alert"]')->length);
    }

    private function parse(string $html): DOMXPath
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();

        return new DOMXPath($document);
    }
}
