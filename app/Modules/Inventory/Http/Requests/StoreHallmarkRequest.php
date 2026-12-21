<?php

namespace App\Modules\Inventory\Http\Requests;

use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Support\MetalPurities;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A HUID is only issued once a piece is back from the centre, so it is refused on a dispatch and
 * required on a verification. It must not belong to any other piece or hallmark record. The piece's
 * own state (sold, already carrying a different HUID) is re-checked by RecordHallmark under a lock.
 *
 * The dispatch date may be up to one day past the server's date: the app clock is UTC, so for a
 * showroom ahead of UTC (India, +5:30) its own "today" is the UTC tomorrow for part of the day.
 */
class StoreHallmarkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('huid'))) {
            $this->merge(['huid' => strtoupper(trim($this->input('huid')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $itemId = (int) $this->input('inventory_item_id');

        return [
            'inventory_item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'center_name' => ['required', 'string', 'max:255'],
            'dispatch_date' => ['required', 'date', 'before_or_equal:tomorrow'],
            'status' => ['required', Rule::in(['dispatched', 'received', 'verified'])],
            'huid' => [
                'nullable', 'required_if:status,verified', 'prohibited_if:status,dispatched',
                'string', 'alpha_num:ascii', 'size:6',
                Rule::unique('inventory_items', 'huid')->ignore($itemId),
                Rule::unique('hallmark_records', 'huid')->where(fn ($query) => $query->where('inventory_item_id', '!=', $itemId)),
            ],
            'purity_verified' => ['nullable', 'string', Rule::in(MetalPurities::purities())],
            'charges' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $purity = $this->input('purity_verified');

                if ($purity === null || $validator->errors()->hasAny(['inventory_item_id', 'purity_verified'])) {
                    return;
                }

                $item = InventoryItem::find((int) $this->input('inventory_item_id'));

                if ($item && $item->purity !== $purity) {
                    $validator->errors()->add('purity_verified', "Piece {$item->item_code} is registered as {$item->purity}, not {$purity}. Correct the piece before recording a hallmark for it.");
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'huid.required_if' => 'Enter the HUID issued for a verified piece.',
            'huid.prohibited_if' => 'A HUID is issued after hallmarking. Leave it empty while the piece is dispatched.',
            'huid.size' => 'A BIS HUID is exactly 6 letters or digits.',
            'huid.alpha_num' => 'A BIS HUID is exactly 6 letters or digits.',
            'huid.unique' => 'This HUID is already linked to another piece.',
            'dispatch_date.before_or_equal' => 'The dispatch date cannot be in the future.',
        ];
    }
}
