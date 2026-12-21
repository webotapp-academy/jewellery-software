<?php

namespace App\Modules\Admin\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarkAttendanceRequest extends FormRequest
{
    /** Shifts offered on the staff page. */
    public const SHIFTS = ['general', 'morning', 'evening'];

    public const STATUSES = ['present', 'half_day', 'absent'];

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
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'shift' => ['required', 'string', Rule::in(self::SHIFTS)],
            'status' => ['required', 'string', Rule::in(self::STATUSES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'shift.in' => 'Choose the general, morning or evening shift.',
            'status.in' => 'Choose present, half day or absent.',
        ];
    }
}
