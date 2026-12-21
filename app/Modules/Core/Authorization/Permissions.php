<?php

namespace App\Modules\Core\Authorization;

use App\Modules\Core\Models\RolePermission;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use InvalidArgumentException;

/**
 * Role permissions from the role_permissions table, enforced only when the owner turns on
 * "Enforce role permissions" in Showroom Settings. Off by default, every role can do everything,
 * which is how the app has always behaved.
 *
 * A module key lets a role view and create/edit in that module. Deleting, cancelling and approving
 * ("manage") also needs the approvals key, or the admin wildcard.
 */
class Permissions
{
    public const SETTING_KEY = 'enforce_role_permissions';

    /** Pseudo-key for areas only an admin may use (settings, branches). */
    public const ADMIN_ONLY = 'admin';

    /** @var list<string> */
    public const MODULES = [
        'pos', 'inventory', 'rates', 'approvals', 'customers', 'reports', 'staff',
        'schemes', 'repairs', 'custom_orders', 'manufacturing', 'accounts', 'purchases',
        self::ADMIN_ONLY,
    ];

    public static function enforced(): bool
    {
        return self::requestCache()['enforced'];
    }

    public static function allows(User $user, string $module): bool
    {
        self::assertKnown($module);

        if (! self::enforced()) {
            return true;
        }

        $granted = self::grantsFor($user);

        if (in_array('*', $granted, true)) {
            return true;
        }

        return $module !== self::ADMIN_ONLY && in_array($module, $granted, true);
    }

    public static function allowsManage(User $user, string $module): bool
    {
        if (! self::allows($user, $module)) {
            return false;
        }

        if (! self::enforced()) {
            return true;
        }

        $granted = self::grantsFor($user);

        return in_array('*', $granted, true) || in_array('approvals', $granted, true);
    }

    /**
     * @return list<string>
     */
    private static function grantsFor(User $user): array
    {
        return self::requestCache()['matrix'][$user->role] ?? [];
    }

    private static function assertKnown(string $module): void
    {
        if (! in_array($module, self::MODULES, true)) {
            throw new InvalidArgumentException("Unknown permission module [{$module}].");
        }
    }

    /**
     * Read once per HTTP request. Kept on the request (not a static or once()) so a settings change
     * shows on the next request in tests, queue workers and Octane alike.
     *
     * @return array{enforced: bool, matrix: array<string, list<string>>}
     */
    private static function requestCache(): array
    {
        $attributes = request()->attributes;

        if (! $attributes->has('permissions.cache')) {
            $enforced = Setting::get(self::SETTING_KEY) === '1';

            $attributes->set('permissions.cache', [
                'enforced' => $enforced,
                'matrix' => $enforced
                    ? RolePermission::all()->mapWithKeys(fn (RolePermission $row) => [$row->role => array_values($row->permissions ?? [])])->all()
                    : [],
            ]);
        }

        return $attributes->get('permissions.cache');
    }
}
