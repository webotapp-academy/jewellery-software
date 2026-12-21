<?php

namespace App\Modules\OldGold\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TransferToRefineryRequest extends FormRequest
{
    /**
     * Route middleware (can:manage,'pos') already decides who may send gold to the refinery.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'refinery_name' => ['required', 'string', 'max:255'],
        ];
    }
}
