<?php

namespace App\Modules\Admin\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideApprovalRequest extends FormRequest
{
    /** The route already carries can:manage,'approvals'. */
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
            'status' => ['required', 'string', Rule::in(['approved', 'rejected'])],
            'decision_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function approves(): bool
    {
        return $this->validated('status') === 'approved';
    }
}
