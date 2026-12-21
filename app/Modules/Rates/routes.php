<?php

/*
 * Rates routes. Loaded inside the auth group in routes/web.php.
 * can:module,'<key>' = may use the module; can:manage,'<key>' = may delete, cancel or approve in it.
 * Keys are quoted: the can middleware reads a bare word as a route parameter name.
 * Both always pass while "Enforce role permissions" is off (Showroom Settings).
 */

use App\Modules\Rates\Http\Controllers\MetalRateController;
use Illuminate\Support\Facades\Route;

Route::get('/rates', [MetalRateController::class, 'index'])->name('rates.index')->middleware("can:module,'rates'");
Route::post('/rates', [MetalRateController::class, 'store'])->name('rates.store')->middleware("can:module,'rates'");
Route::post('/rates/sync', [MetalRateController::class, 'syncLiveRates'])->name('rates.sync')->middleware("can:module,'rates'");
Route::post('/rates/{metalRate}/approve', [MetalRateController::class, 'approve'])->name('rates.approve')->middleware("can:manage,'rates'");
Route::delete('/rates/{metalRate}', [MetalRateController::class, 'destroy'])->name('rates.destroy')->middleware("can:manage,'rates'");
