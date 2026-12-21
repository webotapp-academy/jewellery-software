<?php

namespace App\Modules\Core\Tests\Feature;

use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Purchases\Models\Supplier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SharedSupportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_unique_code_steps_past_a_code_that_is_already_taken(): void
    {
        $next = Supplier::max('id') + 1;
        Supplier::create(['code' => 'SUP-'.$next, 'name' => 'Took the next code first']);

        $supplier = UniqueCode::create(fn (int $attempt) => Supplier::create([
            'code' => 'SUP-'.($next + $attempt),
            'name' => 'Raced supplier',
        ]));

        $this->assertNotSame('SUP-'.$next, $supplier->code);
        $this->assertSame(1, Supplier::where('name', 'Raced supplier')->count());
    }

    public function test_unique_code_retries_inside_an_outer_transaction(): void
    {
        $taken = Supplier::firstOrFail()->code;

        $supplier = DB::transaction(fn () => UniqueCode::create(fn (int $attempt) => Supplier::create([
            'code' => $attempt === 0 ? $taken : 'SUP-FRESH',
            'name' => 'Inside a transaction',
        ])));

        $this->assertSame('SUP-FRESH', $supplier->fresh()->code);
    }

    public function test_unique_code_gives_up_after_the_last_attempt(): void
    {
        $taken = Supplier::firstOrFail()->code;

        $this->expectException(UniqueConstraintViolationException::class);

        UniqueCode::create(fn () => Supplier::create(['code' => $taken, 'name' => 'Always clashes']), attempts: 2);
    }

    public function test_delete_guard_names_what_still_depends_on_the_record(): void
    {
        $supplier = Supplier::has('purchaseInvoices')->firstOrFail();
        $bills = $supplier->purchaseInvoices()->count();

        try {
            DeleteGuard::ensureUnused($supplier, $supplier->name, ['purchaseInvoices' => 'purchase bill(s)', 'purchaseOrders' => 'purchase order(s)']);
            $this->fail('Expected the delete to be refused.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("Can't delete {$supplier->name}: it still has {$bills} purchase bill(s)", $exception->errors()['delete'][0]);
        }
    }

    public function test_delete_guard_allows_a_record_with_no_dependants(): void
    {
        $supplier = Supplier::create(['code' => 'SUP-EMPTY', 'name' => 'No history']);

        DeleteGuard::ensureUnused($supplier, $supplier->name, ['purchaseInvoices' => 'purchase bill(s)', 'payments' => 'payment(s)']);

        $this->assertTrue($supplier->exists);
    }
}
