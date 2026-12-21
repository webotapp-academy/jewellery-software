<?php

namespace App\Modules\Admin\Actions;

use App\Modules\Admin\Support\StaffRoles;
use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\UniqueCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Registers an employee with the next free EMP-### code.
 */
class RegisterStaff
{
    /**
     * @param  array{name: string, email: string, password: string, branch_id: int|string, role: string, phone?: string|null, salary?: numeric-string|float|int|null, commission_rate?: numeric-string|float|int|null, monthly_target?: numeric-string|float|int|null}  $data
     *
     * @throws ValidationException when a non-admin tries to create a full-access account
     */
    public function handle(array $data, User $registeredBy): User
    {
        if (StaffRoles::isFullAccess($data['role']) && ! $registeredBy->canUseModule(Permissions::ADMIN_ONLY)) {
            throw ValidationException::withMessages([
                'role' => 'Only an admin can register another full-access account. Choose a different role.',
            ]);
        }

        $employee = UniqueCode::create(fn (int $attempt): User => User::create([
            'branch_id' => (int) $data['branch_id'],
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'phone' => $data['phone'] ?? null,
            'employee_code' => 'EMP-'.str_pad((string) ((User::max('id') ?? 0) + 1 + $attempt), 3, '0', STR_PAD_LEFT),
            'salary' => $data['salary'] ?? 0,
            'commission_rate' => $data['commission_rate'] ?? 0,
            'monthly_target' => $data['monthly_target'] ?? 0,
        ]));

        AuditService::log('Staff', 'create', "Registered employee {$employee->name} ({$employee->employee_code}) as {$employee->role}", $employee);

        return $employee;
    }
}
