<?php

namespace App\Modules\Admin\Http\Requests;

use App\Modules\Core\Models\RolePermission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffRequest extends FormRequest
{
    /** The route already carries can:module,'staff'. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'max:255'],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'role' => ['required', 'string', Rule::in(RolePermission::pluck('role')->all())],
            'phone' => ['nullable', 'string', 'max:30'],
            'salary' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'monthly_target' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.in' => 'Choose one of the roles listed under Approvals & Audit.',
            'branch_id.exists' => 'Choose an active branch.',
        ];
    }
}
