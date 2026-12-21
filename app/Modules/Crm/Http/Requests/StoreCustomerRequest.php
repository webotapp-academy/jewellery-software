<?php

namespace App\Modules\Crm\Http\Requests;

use App\Modules\Crm\Support\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalises the phone before the unique check and upper-cases the PAN.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => is_string($this->input('phone')) ? PhoneNumber::normalise($this->input('phone')) : $this->input('phone'),
            'pan_number' => is_string($this->input('pan_number')) ? strtoupper(trim($this->input('pan_number'))) : $this->input('pan_number'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! PhoneNumber::isValid($value)) {
                        $fail('Enter a 10-digit mobile number, or an international number starting with +.');
                    }
                },
                Rule::unique('customers', 'phone'),
            ],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'dob' => ['nullable', 'date', 'before_or_equal:today'],
            'anniversary' => ['nullable', 'date'],
            'pan_number' => ['nullable', 'string', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'group_tier' => ['required', Rule::in(['standard', 'silver', 'gold', 'vip'])],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'preferences' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.unique' => 'A customer with this mobile number already exists.',
            'pan_number.regex' => 'PAN must be 5 letters, 4 digits and a letter, like ABCDE1234F.',
            'dob.before_or_equal' => 'Date of birth cannot be in the future.',
        ];
    }
}
