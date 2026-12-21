<?php

namespace App\Modules\Billing\Tests\Feature;

use App\Modules\Billing\Actions\DecideSalesReturn;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\ApprovalRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteInvoiceTest extends TestCase
{
    use BillingScenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->user());
    }

    public function test_live_sale_cannot_be_deleted(): void
    {
        $piece = $this->availablePiece();
        $invoice = $this->sell($piece);

        $this->delete(route('pos.invoices.destroy', $invoice))
            ->assertSessionHasErrors(['delete' => "Can't delete {$invoice->invoice_no}: only estimates and cancelled invoices can be deleted. Cancel it first."]);

        $this->assertModelExists($invoice);
        $this->assertSame('sold', $piece->fresh()->status);
    }

    public function test_cancelled_invoice_is_deleted_without_touching_stock_again(): void
    {
        $piece = $this->availablePiece();
        $invoice = $this->sell($piece);
        $this->post(route('pos.cancel', $invoice))->assertSessionHasNoErrors();
        $this->sell($piece);

        $this->delete(route('pos.invoices.destroy', $invoice))->assertSessionHasNoErrors();

        $this->assertModelMissing($invoice);
        $this->assertSame(0, InvoiceItem::where('invoice_id', $invoice->id)->count());
        $this->assertSame('sold', $piece->fresh()->status);
        $this->assertTrue(ActivityLog::where('action', 'delete_invoice')->where('description', 'like', "%{$invoice->invoice_no}%")->exists());
    }

    public function test_estimate_is_deleted(): void
    {
        $piece = $this->availablePiece();
        $estimate = $this->sell($piece, ['invoice_type' => 'estimate']);

        $this->delete(route('pos.invoices.destroy', $estimate))->assertSessionHasNoErrors();

        $this->assertModelMissing($estimate);
        $this->assertSame('available', $piece->fresh()->status);
    }

    public function test_cancelled_invoice_with_a_return_on_record_is_kept(): void
    {
        $invoice = $this->sell($this->availablePiece());
        $return = SalesReturn::create(['return_no' => 'RET-REJ001', 'invoice_id' => $invoice->id, 'branch_id' => $invoice->branch_id, 'reason' => 'Size', 'status' => 'pending_approval']);
        app(DecideSalesReturn::class)->decide(new ApprovalRequest(['subject_id' => $return->id]), false, $this->user());
        $this->post(route('pos.cancel', $invoice))->assertSessionHasNoErrors();

        $this->delete(route('pos.invoices.destroy', $invoice))
            ->assertSessionHasErrors(['delete' => "Can't delete {$invoice->invoice_no}: it still has 1 sales return(s)."]);

        $this->assertModelExists($invoice);
        $this->assertModelExists($return);
    }
}
