<?php

namespace App\Modules\Admin\Tests\Feature;

use App\Modules\Admin\Models\Attendance;
use App\Modules\Admin\Models\LeaveRequest;
use App\Modules\Admin\Models\SalaryPayment;
use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\RolePermission;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_registers_staff_with_the_next_employee_code_and_audits_it(): void
    {
        $this->post(route('admin.staff.store'), $this->staffPayload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $employee = User::where('email', 'new.cashier@example.test')->firstOrFail();
        $this->assertSame('EMP-'.str_pad((string) $employee->id, 3, '0', STR_PAD_LEFT), $employee->employee_code);
        $this->assertSame('cashier', $employee->role);
        $this->assertTrue(Hash::check('secret-pass', $employee->password));

        $log = ActivityLog::where('module', 'Staff')->where('action', 'create')->sole();
        $this->assertStringNotContainsString('new.cashier@example.test', $log->description);
        $this->assertStringNotContainsString('9876543210', $log->description);
    }

    public function test_employee_code_steps_past_a_code_that_is_already_taken(): void
    {
        $nextCode = 'EMP-'.str_pad((string) (User::max('id') + 1), 3, '0', STR_PAD_LEFT);
        User::where('email', 'cashier@jewelerp.in')->update(['employee_code' => $nextCode]);

        $this->post(route('admin.staff.store'), $this->staffPayload())->assertSessionHasNoErrors();

        $employee = User::where('email', 'new.cashier@example.test')->firstOrFail();
        $this->assertNotSame($nextCode, $employee->employee_code);
        $this->assertStringStartsWith('EMP-', $employee->employee_code);
    }

    public function test_rejects_a_role_that_is_not_in_the_permission_matrix(): void
    {
        $this->post(route('admin.staff.store'), $this->staffPayload(['role' => 'superuser']))
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'new.cashier@example.test']);
    }

    public function test_rejects_an_inactive_branch_and_out_of_range_numbers(): void
    {
        $closed = Branch::create(['name' => 'Closed Outlet', 'code' => 'CLS-1', 'is_active' => false]);

        $this->post(route('admin.staff.store'), $this->staffPayload([
            'branch_id' => $closed->id,
            'commission_rate' => 150,
            'salary' => -1,
            'phone' => str_repeat('9', 31),
        ]))->assertSessionHasErrors(['branch_id', 'commission_rate', 'salary', 'phone']);

        $this->assertDatabaseMissing('users', ['email' => 'new.cashier@example.test']);
    }

    public function test_only_an_admin_can_register_a_full_access_account_when_roles_are_enforced(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
        $manager = User::where('email', 'manager@jewelerp.in')->firstOrFail();

        $this->actingAs($manager)
            ->post(route('admin.staff.store'), $this->staffPayload(['role' => 'admin']))
            ->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'new.cashier@example.test']);

        $this->actingAs($this->admin)
            ->post(route('admin.staff.store'), $this->staffPayload(['role' => 'admin']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'new.cashier@example.test', 'role' => 'admin']);
    }

    public function test_deletes_staff_without_history_and_audits_it(): void
    {
        $employee = $this->freshEmployee();

        $this->delete(route('admin.staff.destroy', $employee))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertModelMissing($employee);
        $this->assertDatabaseHas('activity_logs', ['module' => 'Staff', 'action' => 'delete']);
    }

    public function test_refuses_to_delete_your_own_account(): void
    {
        $this->delete(route('admin.staff.destroy', $this->admin))->assertSessionHasErrors('delete');

        $this->assertModelExists($this->admin);
    }

    public function test_refuses_to_delete_the_last_active_admin(): void
    {
        $manager = User::where('email', 'manager@jewelerp.in')->firstOrFail();

        $this->actingAs($manager)
            ->delete(route('admin.staff.destroy', $this->admin))
            ->assertSessionHasErrors(['delete' => "Can't delete {$this->admin->name}: they are the last active admin. Register another admin first."]);

        $this->assertModelExists($this->admin);
    }

    public function test_an_admin_can_be_deleted_while_another_active_admin_remains(): void
    {
        $secondAdmin = $this->freshEmployee(['role' => 'admin']);

        $this->delete(route('admin.staff.destroy', $secondAdmin))->assertSessionHasNoErrors();
        $this->assertModelMissing($secondAdmin);

        $onlyActiveAdmin = $this->freshEmployee(['role' => 'admin', 'email' => 'other.admin@example.test', 'employee_code' => 'EMP-T02']);
        $this->admin->update(['is_active' => false]);
        $manager = User::where('email', 'manager@jewelerp.in')->firstOrFail();

        $this->actingAs($manager)
            ->delete(route('admin.staff.destroy', $onlyActiveAdmin))
            ->assertSessionHasErrors('delete');
        $this->assertModelExists($onlyActiveAdmin);
    }

    public function test_only_an_admin_can_delete_a_full_access_account_when_roles_are_enforced(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
        $secondAdmin = $this->freshEmployee(['role' => 'admin']);
        $manager = User::where('email', 'manager@jewelerp.in')->firstOrFail();

        $this->actingAs($manager)
            ->delete(route('admin.staff.destroy', $secondAdmin))
            ->assertSessionHasErrors('delete');

        $this->assertModelExists($secondAdmin);
    }

    public function test_refuses_to_delete_staff_whose_salary_history_would_be_erased(): void
    {
        $employee = $this->freshEmployee();
        SalaryPayment::create([
            'user_id' => $employee->id,
            'branch_id' => $employee->branch_id,
            'month' => '2026-11',
            'net_paid' => 30000,
            'paid_at' => '2026-11-30',
        ]);

        $this->delete(route('admin.staff.destroy', $employee))
            ->assertSessionHasErrors(['delete' => "Can't delete {$employee->name}: they still have 1 salary payment(s). Deactivate the account instead."]);

        $this->assertModelExists($employee);
        $this->assertSame(1, SalaryPayment::where('user_id', $employee->id)->count());
    }

    public function test_refuses_to_delete_staff_whose_attendance_or_leave_history_would_be_erased(): void
    {
        $employee = $this->freshEmployee();
        Attendance::create(['user_id' => $employee->id, 'branch_id' => $employee->branch_id, 'date' => today(), 'status' => 'present']);
        LeaveRequest::create([
            'user_id' => $employee->id,
            'branch_id' => $employee->branch_id,
            'start_date' => today()->addDay(),
            'end_date' => today()->addDays(2),
            'reason' => 'Family function',
        ]);

        $this->delete(route('admin.staff.destroy', $employee))
            ->assertSessionHasErrors(['delete' => "Can't delete {$employee->name}: they still have 1 attendance record(s) and 1 leave request(s). Deactivate the account instead."]);

        $this->assertModelExists($employee);
        $this->assertSame(1, Attendance::where('user_id', $employee->id)->count());
    }

    public function test_an_employee_with_history_can_be_deactivated_which_ends_their_session_and_blocks_login(): void
    {
        $employee = $this->freshEmployee();
        Attendance::create(['user_id' => $employee->id, 'branch_id' => $employee->branch_id, 'date' => today(), 'status' => 'present']);

        $this->patch(route('admin.staff.active', $employee), ['active' => '0'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertFalse($employee->fresh()->is_active);
        $this->assertSame(1, Attendance::where('user_id', $employee->id)->count());
        $this->assertDatabaseHas('activity_logs', ['module' => 'Staff', 'action' => 'deactivate']);

        $this->actingAs($employee->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post(route('login.post'), ['email' => $employee->email, 'password' => 'secret-pass'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_deactivated_employee_can_be_reactivated(): void
    {
        $employee = $this->freshEmployee(['is_active' => false]);

        $this->patch(route('admin.staff.active', $employee), ['active' => '1'])->assertSessionHasNoErrors();

        $this->assertTrue($employee->fresh()->is_active);
        $this->assertDatabaseHas('activity_logs', ['module' => 'Staff', 'action' => 'reactivate']);
    }

    public function test_deactivation_refuses_yourself_and_the_last_active_admin(): void
    {
        $this->patch(route('admin.staff.active', $this->admin), ['active' => '0'])
            ->assertSessionHasErrors(['delete' => "You can't deactivate your own account while you are signed in with it."]);

        $this->actingAs(User::where('email', 'manager@jewelerp.in')->firstOrFail())
            ->patch(route('admin.staff.active', $this->admin), ['active' => '0'])
            ->assertSessionHasErrors(['delete' => "Can't deactivate {$this->admin->name}: they are the last active admin. Register another admin first."]);

        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_only_an_admin_can_reactivate_a_full_access_account_when_roles_are_enforced(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
        $formerAdmin = $this->freshEmployee(['role' => 'admin', 'is_active' => false]);

        $this->actingAs(User::where('email', 'manager@jewelerp.in')->firstOrFail())
            ->patch(route('admin.staff.active', $formerAdmin), ['active' => '1'])
            ->assertSessionHasErrors('delete');

        $this->assertFalse($formerAdmin->fresh()->is_active);
    }

    public function test_staff_delete_button_is_hidden_from_roles_that_cannot_manage_staff(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
        RolePermission::where('role', 'cashier')->firstOrFail()->update(['permissions' => ['pos', 'customers', 'staff']]);
        $employee = $this->freshEmployee();

        $this->actingAs(User::where('email', 'manager@jewelerp.in')->firstOrFail())
            ->get(route('admin.staff'))
            ->assertOk()
            ->assertSee(route('admin.staff.destroy', $employee));

        $this->actingAs(User::where('email', 'cashier@jewelerp.in')->firstOrFail())
            ->get(route('admin.staff'))
            ->assertOk()
            ->assertDontSee(route('admin.staff.destroy', $employee))
            ->assertDontSee(route('admin.staff.active', $employee));
    }

    public function test_marks_attendance_at_the_employee_branch_and_audits_it(): void
    {
        Carbon::setTestNow(today()->setTime(10, 15));
        $employee = $this->freshEmployee();

        $this->post(route('admin.attendance'), ['user_id' => $employee->id, 'shift' => 'morning', 'status' => 'present'])
            ->assertSessionHasNoErrors();

        $attendance = Attendance::where('user_id', $employee->id)->sole();
        $this->assertSame($employee->branch_id, $attendance->branch_id);
        $this->assertSame('10:15:00', $attendance->check_in);
        $this->assertSame('morning', $attendance->shift);
        $this->assertDatabaseHas('activity_logs', ['module' => 'Staff', 'action' => 'attendance']);
    }

    public function test_marking_again_keeps_the_first_check_in_and_absence_clears_it(): void
    {
        $employee = $this->freshEmployee();

        Carbon::setTestNow(today()->setTime(9, 30));
        $this->post(route('admin.attendance'), ['user_id' => $employee->id, 'shift' => 'general', 'status' => 'present']);

        Carbon::setTestNow(today()->setTime(14, 0));
        $this->post(route('admin.attendance'), ['user_id' => $employee->id, 'shift' => 'general', 'status' => 'half_day']);
        $this->assertSame('09:30:00', Attendance::where('user_id', $employee->id)->sole()->check_in);

        $this->post(route('admin.attendance'), ['user_id' => $employee->id, 'shift' => 'general', 'status' => 'absent']);
        $attendance = Attendance::where('user_id', $employee->id)->sole();
        $this->assertSame('absent', $attendance->status);
        $this->assertNull($attendance->check_in);
    }

    public function test_absent_on_first_mark_records_no_check_in(): void
    {
        $employee = $this->freshEmployee();

        $this->post(route('admin.attendance'), ['user_id' => $employee->id, 'shift' => 'general', 'status' => 'absent'])
            ->assertSessionHasNoErrors();

        $this->assertNull(Attendance::where('user_id', $employee->id)->sole()->check_in);
    }

    public function test_refuses_attendance_for_staff_without_a_branch_or_inactive_staff(): void
    {
        $unassigned = $this->freshEmployee(['branch_id' => null]);
        $this->post(route('admin.attendance'), ['user_id' => $unassigned->id, 'shift' => 'general', 'status' => 'present'])
            ->assertSessionHasErrors('user_id');

        $inactive = $this->freshEmployee(['is_active' => false, 'email' => 'inactive@example.test', 'employee_code' => 'EMP-T02']);
        $this->post(route('admin.attendance'), ['user_id' => $inactive->id, 'shift' => 'general', 'status' => 'present'])
            ->assertSessionHasErrors('user_id');

        $this->assertSame(0, Attendance::whereIn('user_id', [$unassigned->id, $inactive->id])->count());
    }

    public function test_rejects_a_shift_that_is_not_offered(): void
    {
        $employee = $this->freshEmployee();

        $this->post(route('admin.attendance'), ['user_id' => $employee->id, 'shift' => 'night', 'status' => 'present'])
            ->assertSessionHasErrors('shift');

        $this->assertSame(0, Attendance::where('user_id', $employee->id)->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function staffPayload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'New Cashier',
            'email' => 'new.cashier@example.test',
            'password' => 'secret-pass',
            'branch_id' => Branch::where('is_head_office', true)->firstOrFail()->id,
            'role' => 'cashier',
            'phone' => '9876543210',
            'salary' => 30000,
            'commission_rate' => 1.5,
            'monthly_target' => 500000,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function freshEmployee(array $overrides = []): User
    {
        return User::create($overrides + [
            'branch_id' => Branch::where('is_head_office', true)->firstOrFail()->id,
            'name' => 'Temporary Staff',
            'email' => 'temp.staff@example.test',
            'password' => Hash::make('secret-pass'),
            'role' => 'salesperson',
            'employee_code' => 'EMP-T01',
            'is_active' => true,
        ]);
    }
}
