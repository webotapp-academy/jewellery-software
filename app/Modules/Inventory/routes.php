<?php

/*
 * Inventory routes. Loaded inside the auth group in routes/web.php.
 * can:module,'<key>' = may use the module; can:manage,'<key>' = may delete, cancel or approve in it.
 * Keys are quoted: the can middleware reads a bare word as a route parameter name.
 * Both always pass while "Enforce role permissions" is off (Showroom Settings).
 */

use App\Modules\Inventory\Http\Controllers\InventoryItemController;
use App\Modules\Inventory\Http\Controllers\LabelController;
use App\Modules\Inventory\Http\Controllers\ProductController;
use App\Modules\Inventory\Http\Controllers\StockControlController;
use App\Modules\Inventory\Http\Controllers\StonesHallmarkController;
use Illuminate\Support\Facades\Route;

Route::get('/products', [ProductController::class, 'index'])->name('products.index')->middleware("can:module,'inventory'");
Route::post('/products', [ProductController::class, 'store'])->name('products.store')->middleware("can:module,'inventory'");
Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy')->middleware("can:manage,'inventory'");
Route::get('/inventory', [InventoryItemController::class, 'index'])->name('inventory.index')->middleware("can:module,'inventory'");
Route::post('/inventory', [InventoryItemController::class, 'store'])->name('inventory.store')->middleware("can:module,'inventory'");
Route::delete('/inventory/{inventoryItem}', [InventoryItemController::class, 'destroy'])->name('inventory.destroy')->middleware("can:manage,'inventory'");
Route::post('/inventory/transfer', [StockControlController::class, 'transfer'])->name('inventory.transfer')->middleware("can:module,'inventory'");
Route::post('/inventory/adjust', [StockControlController::class, 'adjust'])->name('inventory.adjust')->middleware("can:module,'inventory'");
Route::get('/inventory/labels', [LabelController::class, 'show'])->name('inventory.labels')->middleware("can:module,'inventory'");
Route::post('/inventory/labels/print', [LabelController::class, 'print'])->name('inventory.labels.print')->middleware("can:module,'inventory'");
Route::get('/stones-hallmark', [StonesHallmarkController::class, 'index'])->name('stones.hallmark')->middleware("can:module,'inventory'");
Route::post('/stones', [StonesHallmarkController::class, 'storeStone'])->name('stones.store')->middleware("can:module,'inventory'");
Route::delete('/stones/{stone}', [StonesHallmarkController::class, 'destroyStone'])->name('stones.destroy')->middleware("can:manage,'inventory'");
Route::post('/hallmark', [StonesHallmarkController::class, 'storeHallmark'])->name('hallmark.store')->middleware("can:module,'inventory'");
Route::delete('/hallmark/{hallmark}', [StonesHallmarkController::class, 'destroyHallmark'])->name('hallmark.destroy')->middleware("can:manage,'inventory'");
