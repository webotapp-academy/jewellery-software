<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A product's pieces cascade with it (and with them their stock history and sale links), so a
 * product is only deleted while nothing hangs off it.
 */
class DeleteProduct
{
    /**
     * @throws ValidationException when pieces or wishlist entries still use the product
     */
    public function handle(Product $product): string
    {
        return DB::transaction(function () use ($product): string {
            $product = Product::whereKey($product->getKey())->lockForUpdate()->firstOrFail();
            $label = "product {$product->sku} ({$product->name})";

            DeleteGuard::ensureUnused($product, $label, Product::DELETE_GUARDS);

            $product->delete();
            AuditService::log('Products', 'delete', "Deleted {$label} (#{$product->id})");

            return $label;
        });
    }
}
