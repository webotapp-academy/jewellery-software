<?php

/*
 * OldGold routes. Loaded inside the auth group in routes/web.php.
 * can:module,'<key>' = may use the module; can:manage,'<key>' = may delete, cancel or approve in it.
 * Keys are quoted: the can middleware reads a bare word as a route parameter name.
 * Both always pass while "Enforce role permissions" is off (Showroom Settings).
 */

use App\Modules\OldGold\Http\Controllers\OldGoldController;
use Illuminate\Support\Facades\Route;

Route::get('/old-gold', [OldGoldController::class, 'index'])->name('old_gold.index')->middleware("can:module,'pos'");
Route::post('/old-gold', [OldGoldController::class, 'store'])->name('old_gold.store')->middleware("can:module,'pos'");
Route::delete('/old-gold/{oldGoldPurchase}', [OldGoldController::class, 'destroy'])->name('old_gold.destroy')->middleware("can:manage,'pos'");
Route::post('/old-gold/{oldGoldPurchase}/refinery', [OldGoldController::class, 'transferRefinery'])->name('old_gold.refinery')->middleware("can:manage,'pos'");
