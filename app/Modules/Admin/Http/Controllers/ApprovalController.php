<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Actions\ApplyApprovalDecision;
use App\Modules\Admin\Http\Requests\DecideApprovalRequest;
use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\LoginHistory;
use App\Modules\Core\Models\RolePermission;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class ApprovalController extends Controller
{
    /** Approval workflows, audit trail, login history and the role matrix. */
    public function index(): View
    {
        $approvals = ApprovalRequest::with(['requester', 'approver', 'branch'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest()
            ->latest('id')
            ->paginate(25);
        $loginHistories = LoginHistory::with('user')->latest('logged_in_at')->take(30)->get();
        $activityLogs = ActivityLog::with(['user', 'branch'])->latest()->take(40)->get();
        $rolePermissions = RolePermission::all();

        return view('admin::security', compact('approvals', 'loginHistories', 'activityLogs', 'rolePermissions'));
    }

    public function decide(DecideApprovalRequest $request, ApprovalRequest $approval, ApplyApprovalDecision $applyDecision): RedirectResponse
    {
        $outcome = $applyDecision->handle($approval, $request->approves(), $request->validated('decision_notes'), $request->user());

        $decided = $outcome['request'];

        return back()->with('success', "Request #{$decided->id} {$decided->status}.");
    }
}
