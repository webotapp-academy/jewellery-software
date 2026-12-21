<?php

/*
 * Sign-in routes. Loaded by CoreServiceProvider with the web middleware only; every other module's
 * routes.php is loaded behind auth by ModuleServiceProvider.
 */

use App\Modules\Core\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
