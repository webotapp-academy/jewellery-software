<?php

/*
 * Admin routes. Loaded inside the auth group in routes/web.php.
 * can:module,'<key>' = may use the module; can:manage,'<key>' = may delete, cancel or approve in it.
 * Keys are quoted: the can middleware reads a bare word as a route parameter name.
 * Both always pass while "Enforce role permissions" is off (Showroom Settings).
 */

use App\Modules\Admin\Http\Controllers\ApprovalController;
use App\Modules\Admin\Http\Controllers\BranchController;
use App\Modules\Admin\Http\Controllers\ReportController;
use App\Modules\Admin\Http\Controllers\StaffController;
use Illuminate\Support\Facades\Route;

Route::get('/staff', [StaffController::class, 'index'])->name('admin.staff')->middleware("can:module,'staff'");
Route::post('/staff', [StaffController::class, 'store'])->name('admin.staff.store')->middleware("can:module,'staff'");
Route::delete('/staff/{user}', [StaffController::class, 'destroy'])->name('admin.staff.destroy')->middleware("can:manage,'staff'");
Route::patch('/staff/{user}/active', [StaffController::class, 'setActive'])->name('admin.staff.active')->middleware("can:manage,'staff'");
Route::post('/staff/attendance', [StaffController::class, 'markAttendance'])->name('admin.attendance')->middleware("can:module,'staff'");
Route::get('/branches', [BranchController::class, 'index'])->name('admin.branches')->middleware("can:module,'admin'");
Route::post('/branches', [BranchController::class, 'store'])->name('admin.branches.store')->middleware("can:module,'admin'");
Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])->name('admin.branches.destroy')->middleware("can:module,'admin'");
Route::get('/security', [ApprovalController::class, 'index'])->name('admin.security')->middleware("can:module,'approvals'");
Route::post('/approvals/{approval}/decide', [ApprovalController::class, 'decide'])->name('admin.approvals.decide')->middleware("can:manage,'approvals'");
Route::get('/reports', [ReportController::class, 'index'])->name('admin.reports')->middleware("can:module,'reports'");
