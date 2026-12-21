<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Facades\DB;

class CreateProduct
{
    /**
     * @param  array{sku: string, name: string, category_id: int|string, product_type: string, metal_type: string, purity: string, making_charge_type: string, making_charge_value: int|float|string, wastage_pct?: int|float|string|null, gst_rate?: int|float|string|null, supplier_id?: int|string|null, description?: string|null}  $data
     */
    public function handle(array $data): Product
    {
        return DB::transaction(function () use ($data): Product {
            $product = Product::create([
                'sku' => $data['sku'],
                'name' => $data['name'],
                'category_id' => $data['category_id'],
                'product_type' => $data['product_type'],
                'metal_type' => $data['metal_type'],
                'purity' => $data['purity'],
                'making_charge_type' => $data['making_charge_type'],
                'making_charge_value' => (float) $data['making_charge_value'],
                'wastage_pct' => (float) ($data['wastage_pct'] ?? 0),
                'gst_rate' => (float) ($data['gst_rate'] ?? 3.0),
                'supplier_id' => $data['supplier_id'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => 'active',
            ]);

            AuditService::log('Products', 'create', "Created product {$product->sku} - {$product->name}", $product);

            return $product;
        });
    }
}
