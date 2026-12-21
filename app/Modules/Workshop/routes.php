<?php

/*
 * Workshop routes. Loaded inside the auth group in routes/web.php.
 * can:module,'<key>' = may use the module; can:manage,'<key>' = may delete, cancel or approve in it.
 * Keys are quoted: the can middleware reads a bare word as a route parameter name.
 * Both always pass while "Enforce role permissions" is off (Showroom Settings).
 */

use App\Modules\Workshop\Http\Controllers\CustomOrderController;
use App\Modules\Workshop\Http\Controllers\ManufacturingOrderController;
use App\Modules\Workshop\Http\Controllers\RepairJobController;
use App\Modules\Workshop\Http\Controllers\WorkshopController;
use Illuminate\Support\Facades\Route;

Route::get('/workshop', [WorkshopController::class, 'index'])->name('workshop.index')->middleware("can:module,'manufacturing','custom_orders','repairs'");
Route::post('/manufacturing', [ManufacturingOrderController::class, 'store'])->name('workshop.mfg.store')->middleware("can:module,'manufacturing'");
Route::post('/manufacturing/{order}/stage', [ManufacturingOrderController::class, 'updateStage'])->name('workshop.mfg.stage')->middleware("can:module,'manufacturing'");
Route::delete('/manufacturing/{order}', [ManufacturingOrderController::class, 'destroy'])->name('workshop.mfg.destroy')->middleware("can:manage,'manufacturing'");
Route::post('/custom-orders', [CustomOrderController::class, 'store'])->name('workshop.custom.store')->middleware("can:module,'custom_orders'");
Route::post('/custom-orders/{order}/status', [CustomOrderController::class, 'updateStatus'])->name('workshop.custom.status')->middleware("can:module,'custom_orders'");
Route::delete('/custom-orders/{order}', [CustomOrderController::class, 'destroy'])->name('workshop.custom.destroy')->middleware("can:manage,'custom_orders'");
Route::post('/repairs', [RepairJobController::class, 'store'])->name('workshop.repair.store')->middleware("can:module,'repairs'");
Route::post('/repairs/{repairJob}/status', [RepairJobController::class, 'updateStatus'])->name('workshop.repair.status')->middleware("can:module,'repairs'");
Route::delete('/repairs/{repairJob}', [RepairJobController::class, 'destroy'])->name('workshop.repair.destroy')->middleware("can:manage,'repairs'");
