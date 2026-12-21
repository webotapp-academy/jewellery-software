<?php

namespace App\Modules\Workshop\Tests\Feature;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\Workshop\Models\CustomOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_creating_an_order_books_it_into_production_and_is_audited(): void
    {
        $this->from(route('workshop.index'))
            ->post(route('workshop.custom.store'), $this->validOrder(['advance_paid' => '20000']))
            ->assertRedirect(route('workshop.index'))
            ->assertSessionHasNoErrors();

        $order = CustomOrder::where('title', 'Bridal Choker')->firstOrFail();
        $this->assertSame('in_production', $order->status);
        $this->assertSame(20000.0, (float) $order->advance_paid);
        $this->assertStringStartsWith('ORD-', $order->order_no);
        $this->assertTrue(ActivityLog::whereMorphedTo('subject', CustomOrder::class)->where('subject_id', $order->id)->where('action', 'create')->exists());
    }

    public function test_a_blank_advance_is_stored_as_zero(): void
    {
        $this->post(route('workshop.custom.store'), $this->validOrder(['advance_paid' => '']))->assertSessionHasNoErrors();

        $this->assertSame(0.0, (float) CustomOrder::where('title', 'Bridal Choker')->firstOrFail()->advance_paid);
    }

    public function test_advance_above_the_estimate_is_refused(): void
    {
        $this->post(route('workshop.custom.store'), $this->validOrder(['estimated_amount' => '100000', 'advance_paid' => '100000.01']))
            ->assertSessionHasErrors(['advance_paid' => "The advance can't be more than the estimated amount."]);

        $this->assertFalse(CustomOrder::where('title', 'Bridal Choker')->exists());
    }

    public function test_create_rejects_unknown_metal_and_purity(): void
    {
        $this->post(route('workshop.custom.store'), $this->validOrder(['metal_type' => 'Copper', 'purity' => 'pure']))
            ->assertSessionHasErrors(['metal_type', 'purity']);
    }

    public function test_create_rejects_a_purity_the_metal_is_not_sold_in(): void
    {
        $this->post(route('workshop.custom.store'), $this->validOrder(['metal_type' => 'Gold', 'purity' => '925']))
            ->assertSessionHasErrors(['purity' => 'Gold is not sold in 925. Choose one of: 24K, 22K, 20K, 18K, 14K, 9K.']);

        $this->assertFalse(CustomOrder::where('title', 'Bridal Choker')->exists());
    }

    public function test_an_order_moves_forward_to_delivery_and_each_move_is_audited(): void
    {
        $order = $this->order(['status' => 'in_production']);

        $this->post(route('workshop.custom.status', $order), ['status' => 'ready'])->assertSessionHasNoErrors();
        $this->post(route('workshop.custom.status', $order), ['status' => 'delivered'])->assertSessionHasNoErrors();

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame(
            [['from' => 'in_production', 'to' => 'ready'], ['from' => 'ready', 'to' => 'delivered']],
            ActivityLog::whereMorphedTo('subject', CustomOrder::class)->where('subject_id', $order->id)->where('action', 'status')->orderBy('id')->pluck('properties')->all(),
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusedMoves(): array
    {
        return [
            'backwards' => ['ready', 'approved'],
            'skipping a step' => ['approved', 'ready'],
            'same status' => ['in_production', 'in_production'],
            'out of delivered' => ['delivered', 'cancelled'],
            'out of cancelled' => ['cancelled', 'pending_approval'],
            'unknown status' => ['in_production', 'shipped'],
        ];
    }

    #[DataProvider('refusedMoves')]
    public function test_moves_outside_the_allowed_transitions_are_refused(string $from, string $to): void
    {
        $order = $this->order(['status' => $from]);

        $this->post(route('workshop.custom.status', $order), ['status' => $to])->assertSessionHasErrors('status');

        $this->assertSame($from, $order->fresh()->status);
    }

    public function test_any_open_order_can_be_cancelled(): void
    {
        $order = $this->order(['status' => 'ready', 'advance_paid' => 5000]);

        $this->post(route('workshop.custom.status', $order), ['status' => 'cancelled'])->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_cancelling_needs_manage_rights_when_roles_are_enforced(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
        $salesperson = User::where('email', 'ananya@jewelerp.in')->firstOrFail();
        $order = $this->order(['status' => 'in_production']);

        $this->actingAs($salesperson)->post(route('workshop.custom.status', $order), ['status' => 'cancelled'])->assertForbidden();
        $this->assertSame('in_production', $order->fresh()->status);

        $this->actingAs($salesperson)->post(route('workshop.custom.status', $order), ['status' => 'ready'])->assertSessionHasNoErrors();
        $this->assertSame('ready', $order->fresh()->status);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function deletableOrders(): array
    {
        return [
            'pending, no advance' => [['status' => 'pending_approval']],
            'cancelled, no advance' => [['status' => 'cancelled']],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('deletableOrders')]
    public function test_orders_without_advance_or_work_can_be_deleted(array $attributes): void
    {
        $order = $this->order($attributes);

        $this->delete(route('workshop.custom.destroy', $order))->assertSessionHasNoErrors();

        $this->assertModelMissing($order);
        $this->assertTrue(ActivityLog::where('module', 'CustomOrder')->where('action', 'delete')->exists());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function protectedOrders(): array
    {
        return [
            'advance taken' => [['status' => 'approved', 'advance_paid' => 5000], 'it has an advance of ₹5,000 recorded. Cancel it instead.'],
            'cancelled with advance' => [['status' => 'cancelled', 'advance_paid' => 5000], 'it has an advance of ₹5,000 recorded.'],
            'in production' => [['status' => 'in_production'], 'it is in production. Cancel it instead.'],
            'ready' => [['status' => 'ready'], 'it is ready. Cancel it instead.'],
            'delivered' => [['status' => 'delivered'], 'it is delivered.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('protectedOrders')]
    public function test_orders_with_an_advance_or_work_started_cannot_be_deleted(array $attributes, string $reason): void
    {
        $order = $this->order($attributes);

        $this->delete(route('workshop.custom.destroy', $order))
            ->assertSessionHasErrors(['delete' => "Can't delete custom order {$order->order_no}: {$reason}"]);

        $this->assertModelExists($order);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validOrder(array $overrides = []): array
    {
        return $overrides + [
            'branch_id' => Branch::firstOrFail()->id,
            'customer_id' => Customer::firstOrFail()->id,
            'title' => 'Bridal Choker',
            'metal_type' => 'Gold',
            'purity' => '22K',
            'estimated_weight' => '40',
            'locked_rate' => '7200',
            'estimated_amount' => '320000',
            'advance_paid' => '0',
            'expected_delivery' => now()->addMonth()->toDateString(),
            'design_notes' => 'Kundan with emerald drops',
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function order(array $overrides = []): CustomOrder
    {
        return CustomOrder::create($overrides + [
            'order_no' => 'ORD-T'.fake()->unique()->numberBetween(1000, 9999),
            'branch_id' => Branch::firstOrFail()->id,
            'customer_id' => Customer::firstOrFail()->id,
            'title' => 'Custom Necklace',
            'metal_type' => 'Gold',
            'purity' => '22K',
            'estimated_weight' => 30,
            'estimated_amount' => 240000,
            'status' => 'pending_approval',
        ]);
    }
}
