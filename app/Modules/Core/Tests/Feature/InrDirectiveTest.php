<?php

namespace App\Modules\Core\Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class InrDirectiveTest extends TestCase
{
    public function test_directive_formats_with_indian_grouping(): void
    {
        $this->assertSame('₹1,23,45,678.90', Blade::render('@inr($amount, 2)', ['amount' => 12345678.9]));
        $this->assertSame('₹1,69,772', Blade::render('@inr($amount, 0)', ['amount' => 169772]));
    }

    public function test_directive_accepts_expressions_with_commas(): void
    {
        $this->assertSame('₹0', Blade::render('@inr(max(0, $due), 0)', ['due' => -50]));
    }
}
