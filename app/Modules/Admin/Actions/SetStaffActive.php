<?php

namespace App\Modules\Admin\Actions;

use App\Modules\Admin\Support\StaffRoles;
use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deactivates or reactivates an employee account. This is how an employee with history leaves: their
 * records stay, but login refuses the account and EnsureUserIsActive signs out an open session on its next
 * request. Deactivating uses the same guards as deleting (not yourself, not the last active admin).
 */
class SetStaffActive
{
    /**
     * @throws ValidationException
     */
    public function handle(User $employee, bool $active, User $changedBy): User
    {
        return DB::transaction(function () use ($employee, $active, $changedBy): User {
            $employee = User::query()->lockForUpdate()->findOrFail($employee->id);

            if ($employee->is_active === $active) {
                return $employee;
            }

            if (! $active) {
                StaffRoles::ensureMayRemoveAccess($employee, $changedBy, 'deactivate');
            } elseif (StaffRoles::isFullAccess($employee->role) && ! $changedBy->canUseModule(Permissions::ADMIN_ONLY)) {
                DeleteGuard::refuse("Only an admin can reactivate {$employee->name}, because the account has full access.");
            }

            $employee->update(['is_active' => $active]);

            AuditService::log('Staff', $active ? 'reactivate' : 'deactivate', ($active ? 'Reactivated' : 'Deactivated')." employee {$employee->name}", $employee);

            return $employee;
        });
    }
}
