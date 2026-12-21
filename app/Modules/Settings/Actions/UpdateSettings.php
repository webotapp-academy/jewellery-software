<?php

namespace App\Modules\Settings\Actions;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\RolePermission;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the showroom profile and billing defaults, and turns role permission enforcement on or off.
 */
class UpdateSettings
{
    /**
     * @param  array<string, mixed>  $data  validated settings, keyed by setting name
     *
     * @throws ValidationException when turning enforcement on would lock the current user out of Settings
     */
    public function handle(array $data, bool $enforce, User $user): void
    {
        $wasEnforced = Permissions::enforced();

        // Turning enforcement on as a role without full access would lock this user out of Settings.
        if ($enforce && ! $wasEnforced && ! in_array('*', RolePermission::where('role', $user->role)->first()?->permissions ?? [], true)) {
            throw ValidationException::withMessages([
                Permissions::SETTING_KEY => 'Only a role with full access (admin) can turn on role permissions; otherwise you would lose access to this page.',
            ]);
        }

        $data[Permissions::SETTING_KEY] = $enforce ? '1' : '0';

        DB::transaction(function () use ($data, $enforce, $wasEnforced): void {
            foreach ($data as $key => $value) {
                Setting::set($key, (string) ($value ?? ''));
            }

            AuditService::log('Settings', 'update', "Updated showroom settings, Business Name: {$data['business_name']}");

            if ($enforce !== $wasEnforced) {
                AuditService::log('Settings', 'role_permissions', $enforce ? 'Turned on role permission enforcement' : 'Turned off role permission enforcement');
            }
        });
    }
}
