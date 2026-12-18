<?php

use App\Http\Controllers\Access\JobTitleController;
use App\Http\Controllers\Access\StaffController;
use App\Http\Controllers\Auth\AuthController;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\Route;

// Every business route goes inside this group: the domain decides which database is used (TEN-01..04).
Route::middleware('tenant')->group(function () {
    Route::get('/business', function (Tenancy $tenancy) {
        $business = $tenancy->current();

        return ['name' => $business?->name, 'acronym' => $business?->acronym];
    });

    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/auth/accept-invitation', [AuthController::class, 'acceptInvitation'])->middleware('throttle:login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Job titles (ACC-02)
        Route::get('/job-titles', [JobTitleController::class, 'index'])->can('staff.view');
        Route::post('/job-titles', [JobTitleController::class, 'store'])->can('staff.manage');
        Route::put('/job-titles/{jobTitle}', [JobTitleController::class, 'update'])->can('staff.manage');
        Route::delete('/job-titles/{jobTitle}', [JobTitleController::class, 'destroy'])->can('staff.manage');

        // Staff (ACC-01..03)
        Route::get('/staff', [StaffController::class, 'index'])->can('staff.view');
        Route::post('/staff', [StaffController::class, 'store'])->can('staff.manage');
        Route::get('/staff/{staff}', [StaffController::class, 'show'])->can('staff.view');
        Route::put('/staff/{staff}', [StaffController::class, 'update'])->can('staff.manage');
        Route::delete('/staff/{staff}', [StaffController::class, 'destroy'])->can('staff.manage');
    });
});
