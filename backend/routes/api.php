<?php

use App\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::middleware('tenant')->group(function () {
    Route::get('/business', function (Tenancy $tenancy) {
        $business = $tenancy->current();

        return ['name' => $business?->name, 'acronym' => $business?->acronym];
    });
});
