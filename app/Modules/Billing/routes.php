<?php

/*
 * Billing routes. Loaded inside the auth group in routes/web.php.
 * can:module,'<key>' = may use the module; can:manage,'<key>' = may delete, cancel or approve in it.
 * Keys are quoted: the can middleware reads a bare word as a route parameter name.
 * Both always pass while "Enforce role permissions" is off (Showroom Settings).
 */

use App\Modules\Billing\Http\Controllers\InvoiceController;
use App\Modules\Billing\Http\Controllers\PosController;
use App\Modules\Billing\Http\Controllers\SalesReturnController;
use Illuminate\Support\Facades\Route;

Route::get('/pos', [PosController::class, 'index'])->name('pos.index')->middleware("can:module,'pos'");
Route::post('/pos/calculate', [PosController::class, 'calculatePreview'])->name('pos.calculate')->middleware("can:module,'pos'");
Route::post('/pos/checkout', [PosController::class, 'store'])->name('pos.store')->middleware("can:module,'pos'");
Route::get('/invoices', [InvoiceController::class, 'index'])->name('pos.invoices')->middleware("can:module,'pos'");
Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('pos.invoice')->middleware("can:module,'pos'");
Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('pos.invoices.destroy')->middleware("can:manage,'pos'");
Route::post('/invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('pos.cancel')->middleware("can:manage,'pos'");
Route::post('/sales-returns', [SalesReturnController::class, 'store'])->name('pos.returns.store')->middleware("can:module,'pos'");
Route::delete('/sales-returns/{salesReturn}', [SalesReturnController::class, 'destroy'])->name('pos.returns.destroy')->middleware("can:manage,'pos'");
