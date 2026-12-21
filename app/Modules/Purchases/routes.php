<?php

/*
 * Purchases routes. Loaded inside the auth group in routes/web.php.
 * can:module,'<key>' = may use the module; can:manage,'<key>' = may delete, cancel or approve in it.
 * Keys are quoted: the can middleware reads a bare word as a route parameter name.
 * Both always pass while "Enforce role permissions" is off (Showroom Settings).
 */

use App\Modules\Purchases\Http\Controllers\PurchaseInvoiceController;
use App\Modules\Purchases\Http\Controllers\SupplierController;
use App\Modules\Purchases\Http\Controllers\SupplierPaymentController;
use Illuminate\Support\Facades\Route;

Route::get('/purchases', [PurchaseInvoiceController::class, 'index'])->name('purchases.index')->middleware("can:module,'purchases'");
Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store')->middleware("can:module,'purchases'");
Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy')->middleware("can:manage,'purchases'");
Route::post('/purchase-invoices', [PurchaseInvoiceController::class, 'store'])->name('purchases.store')->middleware("can:module,'purchases'");
Route::delete('/purchase-invoices/{purchaseInvoice}', [PurchaseInvoiceController::class, 'destroy'])->name('purchases.destroy')->middleware("can:manage,'purchases'");
Route::post('/supplier-payments', [SupplierPaymentController::class, 'store'])->name('suppliers.pay')->middleware("can:module,'purchases'");
