<?php

/*
 * Schemes routes. Loaded inside the auth group in routes/web.php.
 * can:module,'<key>' = may use the module; can:manage,'<key>' = may delete, cancel or approve in it.
 * Keys are quoted: the can middleware reads a bare word as a route parameter name.
 * Both always pass while "Enforce role permissions" is off (Showroom Settings).
 */

use App\Modules\Schemes\Http\Controllers\GoldSchemeController;
use App\Modules\Schemes\Http\Controllers\SchemeInstallmentController;
use Illuminate\Support\Facades\Route;

Route::get('/schemes', [GoldSchemeController::class, 'index'])->name('schemes.index')->middleware("can:module,'schemes'");
Route::post('/schemes', [GoldSchemeController::class, 'store'])->name('schemes.store')->middleware("can:module,'schemes'");
Route::delete('/schemes/{scheme}', [GoldSchemeController::class, 'destroy'])->name('schemes.destroy')->middleware("can:manage,'schemes'");
Route::post('/schemes/installments/{installment}/pay', [SchemeInstallmentController::class, 'pay'])->name('schemes.pay')->middleware("can:module,'schemes'");
