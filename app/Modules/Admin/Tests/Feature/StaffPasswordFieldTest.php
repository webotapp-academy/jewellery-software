<?php

namespace App\Modules\Admin\Tests\Feature;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use DOMDocument;
use DOMElement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffPasswordFieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_new_staff_password_is_not_prefilled_and_states_the_server_rule(): void
    {
        $password = $this->passwordInput($this->get(route('admin.staff'))->assertOk()->getContent());

        $this->assertFalse($password->hasAttribute('value'));
        $this->assertSame('6', $password->getAttribute('minlength'));
        $this->assertSame('staff-password-hint', $password->getAttribute('aria-describedby'));
    }

    public function test_short_password_is_rejected_on_the_field(): void
    {
        $html = $this->from(route('admin.staff'))
            ->followingRedirects()
            ->post(route('admin.staff.store'), [
                'name' => 'New Cashier',
                'email' => 'cashier.new@example.test',
                'password' => '12345',
                'branch_id' => Branch::firstOrFail()->id,
                'role' => 'cashier',
            ])
            ->assertOk()
            ->getContent();

        $password = $this->passwordInput($html);
        $this->assertSame('true', $password->getAttribute('aria-invalid'));
        $this->assertSame('staff-password-hint staff-password-error', $password->getAttribute('aria-describedby'));
        $this->assertFalse($password->hasAttribute('value'), 'A rejected password must not be echoed back.');
        $this->assertDatabaseMissing('users', ['email' => 'cashier.new@example.test']);
    }

    private function passwordInput(string $html): DOMElement
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();

        return $document->getElementById('staff-password');
    }
}
