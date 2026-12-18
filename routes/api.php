<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Middleware\AuthenticateSyncClient;

Route::post('/login', [AuthController::class, 'login']);

// SSO API: endpoint untuk sistem klien mengambil data user setelah mendapat access token
Route::middleware('auth:api')->group(function () {
    Route::get('/user', [UserController::class, 'show']);
});

// Sync API: Bearer token client_credentials + izin per client
Route::prefix('sync')
    ->middleware([AuthenticateSyncClient::class, 'throttle:sync-client'])
    ->group(function () {
        Route::get('/users', [SyncController::class, 'pull']);
        Route::post('/users', [SyncController::class, 'store']);
        Route::patch('/users/{ssoId}', [SyncController::class, 'update']);
        Route::delete('/users/{ssoId}', [SyncController::class, 'destroy']);
    });
