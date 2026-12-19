<?php

use App\Http\Controllers\AdminDashboardApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// API dashboard admin: dilindungi bearer token Sanctum (personal access token milik admin).
Route::get('/admin/dashboard', [AdminDashboardApiController::class, 'ringkasan'])
    ->middleware(['auth:sanctum', 'ability:admin-dashboard']);
