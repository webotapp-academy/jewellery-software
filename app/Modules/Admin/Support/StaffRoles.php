<?php

namespace App\Modules\Admin\Support;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\RolePermission;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\DeleteGuard;
use Illuminate\Validation\ValidationException;

/**
 * Which roles count as admins for the staff guards: "admin" itself plus any role granted the "*" wildcard.
 */
class StaffRoles
{
    /**
     * @return list<string>
     */
    public static function fullAccess(): array
    {
        $wildcardRoles = RolePermission::all()
            ->filter(fn (RolePermission $row): bool => in_array('*', $row->permissions ?? [], true))
            ->pluck('role')
            ->all();

        return array_values(array_unique(['admin', ...$wildcardRoles]));
    }

    public static function isFullAccess(string $role): bool
    {
        return in_array($role, self::fullAccess(), true);
    }

    /**
     * Guards shared by deleting and deactivating an account: never yourself, a full-access account only by an
     * admin, and never the last active admin. Call inside a transaction with $employee locked.
     *
     * @param  string  $verb  "delete" or "deactivate", for the message
     *
     * @throws ValidationException under the "delete" key, like every DeleteGuard refusal
     */
    public static function ensureMayRemoveAccess(User $employee, User $actor, string $verb): void
    {
        if ($employee->is($actor)) {
            DeleteGuard::refuse("You can't {$verb} your own account while you are signed in with it.");
        }

        $fullAccessRoles = self::fullAccess();

        if (! in_array($employee->role, $fullAccessRoles, true)) {
            return;
        }

        if (! $actor->canUseModule(Permissions::ADMIN_ONLY)) {
            DeleteGuard::refuse("Only an admin can {$verb} {$employee->name}, because the account has full access.");
        }

        $otherActiveAdmins = User::query()
            ->whereIn('role', $fullAccessRoles)
            ->where('is_active', true)
            ->whereKeyNot($employee->id)
            ->lockForUpdate()
            ->count();

        if ($employee->is_active && $otherActiveAdmins === 0) {
            DeleteGuard::refuse("Can't {$verb} {$employee->name}: they are the last active admin. Register another admin first.");
        }
    }
}
