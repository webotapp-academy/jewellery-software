<?php

namespace App\Modules\Crm\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Crm\Models\Customer;

class RegisterCustomer
{
    /**
     * @param  array{name: string, phone: string, email?: ?string, address?: ?string, dob?: ?string, anniversary?: ?string, pan_number?: ?string, group_tier: string, credit_limit?: numeric-string|int|float|null, preferences?: ?string}  $data
     */
    public function handle(array $data): Customer
    {
        $data['credit_limit'] = $data['credit_limit'] ?? 0;

        $customer = UniqueCode::create(fn (int $attempt): Customer => Customer::create($data + [
            'customer_code' => 'CUST-'.str_pad((string) ((Customer::max('id') ?? 0) + 1 + $attempt), 4, '0', STR_PAD_LEFT),
        ]));

        AuditService::log('CRM', 'create', "Registered customer {$customer->name} ({$customer->customer_code})", $customer);

        return $customer;
    }
}
