<?php

namespace App\Modules\Workshop\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Workshop\Actions\CreateRepairJob;
use App\Modules\Workshop\Actions\DeleteRepairJob;
use App\Modules\Workshop\Actions\UpdateRepairJob;
use App\Modules\Workshop\Http\Requests\StoreRepairJobRequest;
use App\Modules\Workshop\Http\Requests\UpdateRepairJobRequest;
use App\Modules\Workshop\Models\RepairJob;
use Illuminate\Http\RedirectResponse;

class RepairJobController extends Controller
{
    public function store(StoreRepairJobRequest $request, CreateRepairJob $createJob): RedirectResponse
    {
        $job = $createJob->handle($request->validated());

        return back()->with('success', "Repair job {$job->job_no} registered.");
    }

    public function updateStatus(RepairJob $repairJob, UpdateRepairJobRequest $request, UpdateRepairJob $updateJob): RedirectResponse
    {
        $updateJob->handle($repairJob, $request->validated('status'), (float) ($request->validated('paid_amount') ?? 0));

        return back()->with('success', "Repair {$repairJob->job_no} updated.");
    }

    public function destroy(RepairJob $repairJob, DeleteRepairJob $deleteJob): RedirectResponse
    {
        $deleteJob->handle($repairJob);

        return back()->with('success', "Repair job {$repairJob->job_no} deleted.");
    }
}
