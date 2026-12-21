<?php

namespace App\Modules\Inventory\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The pieces on a label sheet: the tag preview (GET) and the print log (POST) both take ids[].
 * The preview may leave ids out (it then shows the latest available pieces); the print log may not.
 */
class LabelItemsRequest extends FormRequest
{
    public const SHEET_SIZE = 24;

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
            'ids' => [$this->isMethod('GET') ? 'nullable' : 'required', 'array', 'max:'.self::SHEET_SIZE],
            'ids.*' => ['required', 'integer', 'distinct', 'exists:inventory_items,id'],
        ];
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_map('intval', $this->validated('ids') ?? []);
    }
}
