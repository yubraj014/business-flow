<?php

use App\Http\Controllers\Access\JobTitleController;
use App\Http\Controllers\Access\RoleController;
use App\Http\Controllers\Access\StaffController;
use App\Http\Controllers\Access\UserController;
use App\Http\Controllers\Access\UserPermissionController;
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

        // Users (ACC-04..10, ACC-18)
        Route::get('/users', [UserController::class, 'index'])->can('users.view');
        Route::post('/users', [UserController::class, 'store'])->can('users.manage');
        Route::put('/users/{user}/role', [UserController::class, 'updateRole'])->can('users.manage');
        Route::post('/users/{user}/disable', [UserController::class, 'disable'])->can('users.manage');
        Route::post('/users/{user}/enable', [UserController::class, 'enable'])->can('users.manage');
        Route::post('/users/{user}/resend-invitation', [UserController::class, 'resendInvitation'])->can('users.manage');

        // Roles and permissions (ACC-11..18)
        Route::get('/permissions', [RoleController::class, 'permissions'])->can('roles.view');
        Route::get('/roles', [RoleController::class, 'index'])->can('roles.view');
        Route::post('/roles', [RoleController::class, 'store'])->can('roles.manage');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->can('roles.manage');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->can('roles.manage');

        Route::get('/users/{user}/permissions', [UserPermissionController::class, 'index'])->can('roles.view');
        Route::put('/users/{user}/permissions/{permission:key}', [UserPermissionController::class, 'update'])
            ->can('roles.manage')->withoutScopedBindings();
        Route::delete('/users/{user}/permissions/{permission:key}', [UserPermissionController::class, 'destroy'])
            ->can('roles.manage')->withoutScopedBindings();
    });
});
