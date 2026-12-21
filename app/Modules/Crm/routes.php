<?php

/*
 * Crm routes. Loaded inside the auth group in routes/web.php.
 * can:module,'<key>' = may use the module; can:manage,'<key>' = may delete, cancel or approve in it.
 * Keys are quoted: the can middleware reads a bare word as a route parameter name.
 * Both always pass while "Enforce role permissions" is off (Showroom Settings).
 */

use App\Modules\Crm\Http\Controllers\CampaignController;
use App\Modules\Crm\Http\Controllers\CustomerController;
use App\Modules\Crm\Http\Controllers\LoyaltyController;
use Illuminate\Support\Facades\Route;

Route::get('/customers', [CustomerController::class, 'index'])->name('crm.index')->middleware("can:module,'customers'");
Route::post('/customers', [CustomerController::class, 'store'])->name('crm.store')->middleware("can:module,'customers'");
Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('crm.show')->middleware("can:module,'customers'");
Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('crm.customers.destroy')->middleware("can:manage,'customers'");
Route::post('/customers/{customer}/loyalty', [LoyaltyController::class, 'store'])->name('crm.loyalty')->middleware("can:module,'customers'");
Route::post('/campaigns', [CampaignController::class, 'store'])->name('crm.campaigns.store')->middleware("can:module,'customers'");
Route::post('/campaigns/direct-greeting', [CampaignController::class, 'storeDirectGreeting'])->name('crm.campaigns.direct')->middleware("can:module,'customers'");
Route::delete('/campaigns/{campaign}', [CampaignController::class, 'destroy'])->name('crm.campaigns.destroy')->middleware("can:manage,'customers'");
