<?php

namespace App\Modules\Admin\Actions;

use App\Modules\Admin\Models\Attendance;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records today's attendance for an employee at their own branch. Marking again the same day updates the
 * record; the first check-in time is kept, and an absence has no check-in time.
 */
class MarkAttendance
{
    /**
     * @param  array{user_id: int|string, shift: string, status: string}  $data
     *
     * @throws ValidationException when the employee has no branch or is inactive
     */
    public function handle(array $data): Attendance
    {
        $employee = User::findOrFail($data['user_id']);

        if ($employee->branch_id === null) {
            throw ValidationException::withMessages([
                'user_id' => "{$employee->name} isn't assigned to a branch, so their attendance can't be recorded.",
            ]);
        }

        if (! $employee->is_active) {
            throw ValidationException::withMessages([
                'user_id' => "{$employee->name}'s account is inactive, so their attendance can't be recorded.",
            ]);
        }

        return DB::transaction(function () use ($employee, $data): Attendance {
            $attendance = Attendance::query()
                ->where('user_id', $employee->id)
                ->whereDate('date', today())
                ->lockForUpdate()
                ->first() ?? new Attendance(['user_id' => $employee->id, 'date' => today()]);

            $isAbsent = $data['status'] === 'absent';

            $attendance->fill([
                'branch_id' => $employee->branch_id,
                'shift' => $data['shift'],
                'status' => $data['status'],
                'check_in' => $isAbsent ? null : ($attendance->check_in ?? now()->format('H:i:s')),
            ])->save();

            AuditService::log('Staff', 'attendance', "Marked {$employee->name} ".str_replace('_', ' ', $data['status'])." ({$data['shift']} shift)", $attendance);

            return $attendance;
        });
    }
}
