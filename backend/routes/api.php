<?php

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

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
    });

    Route::post('/auth/accept-invitation', [AuthController::class, 'acceptInvitation'])->middleware('throttle:login');
});
