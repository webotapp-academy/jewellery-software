<?php

namespace App\Modules\Purchases\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Purchases\Models\Supplier;

class CreateSupplier
{
    /**
     * Registers a supplier under the next free SUP-### code.
     *
     * @param  array{name: string, phone?: ?string, email?: ?string, gstin?: ?string, address?: ?string, category: string, credit_days?: ?int, credit_limit?: float|string|null}  $data
     */
    public function handle(array $data): Supplier
    {
        $attributes = [
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'gstin' => $data['gstin'] ?? null,
            'address' => $data['address'] ?? null,
            'category' => $data['category'],
        ];

        // Both columns are NOT NULL with defaults; a blank field keeps the default.
        if (isset($data['credit_days'])) {
            $attributes['credit_days'] = (int) $data['credit_days'];
        }
        if (isset($data['credit_limit'])) {
            $attributes['credit_limit'] = $data['credit_limit'];
        }

        $supplier = UniqueCode::create(fn (int $attempt): Supplier => Supplier::create($attributes + [
            'code' => 'SUP-'.str_pad((string) ((Supplier::max('id') ?? 0) + 1 + $attempt), 3, '0', STR_PAD_LEFT),
        ]));

        AuditService::log('Suppliers', 'create', "Registered supplier {$supplier->name} ({$supplier->code})", $supplier);

        return $supplier;
    }
}
