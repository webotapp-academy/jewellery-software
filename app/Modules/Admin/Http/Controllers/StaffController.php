<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Actions\DeleteStaff;
use App\Modules\Admin\Actions\MarkAttendance;
use App\Modules\Admin\Actions\RegisterStaff;
use App\Modules\Admin\Actions\SetStaffActive;
use App\Modules\Admin\Http\Requests\MarkAttendanceRequest;
use App\Modules\Admin\Http\Requests\StoreStaffRequest;
use App\Modules\Admin\Models\Attendance;
use App\Modules\Admin\Models\LeaveRequest;
use App\Modules\Admin\Models\SalaryPayment;
use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StaffController extends Controller
{
    public function index(): View
    {
        $users = User::with('branch')->latest()->get();
        $branches = Branch::where('is_active', true)->get();
        $attendances = Attendance::with(['user', 'branch'])->whereDate('date', today())->get();
        $leaves = LeaveRequest::with('user')->latest()->take(15)->get();
        $salaries = SalaryPayment::with('user')->latest()->take(15)->get();

        return view('admin::staff', compact('users', 'branches', 'attendances', 'leaves', 'salaries'));
    }

    public function store(StoreStaffRequest $request, RegisterStaff $registerStaff): RedirectResponse
    {
        $registerStaff->handle($request->validated(), $request->user());

        return back()->with('success', 'Employee registered.');
    }

    public function destroy(Request $request, User $user, DeleteStaff $deleteStaff): RedirectResponse
    {
        $name = $deleteStaff->handle($user, $request->user());

        return back()->with('success', "Employee {$name} deleted successfully.");
    }

    public function setActive(Request $request, User $user, SetStaffActive $setStaffActive): RedirectResponse
    {
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];
        $employee = $setStaffActive->handle($user, (bool) $active, $request->user());

        return back()->with('success', $employee->is_active ? "{$employee->name} can sign in again." : "{$employee->name} is deactivated and can no longer sign in.");
    }

    public function markAttendance(MarkAttendanceRequest $request, MarkAttendance $markAttendance): RedirectResponse
    {
        $attendance = $markAttendance->handle($request->validated());

        return back()->with('success', "Attendance marked for {$attendance->user->name}.");
    }
}
