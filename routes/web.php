<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserImportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\OrganizationTypeController;
use App\Http\Controllers\OrganizationUnitController;
use App\Http\Controllers\SsoClientController;
use App\Http\Controllers\SsoKeysController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\SsoSyncController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will be
| assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return redirect('/login');
});

// Authentication routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

// Protected routes
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    
    // Profile routes
    Route::get('/profile', [App\Http\Controllers\ProfileController::class, 'index'])->name('profile.index');

    // User Management routes
    Route::middleware('permission:manage_users')->group(function () {
        Route::resource('users', UserController::class);
        Route::get('users-import', [UserImportController::class, 'showImportForm'])->name('users.import');
        Route::post('users-import', [UserImportController::class, 'import'])->name('users.import.process');
        Route::get('users-import/template', [UserImportController::class, 'downloadTemplate'])->name('users.import.template');
    });

    // Role Management routes
    Route::middleware('permission:manage_roles')->group(function () {
        Route::resource('roles', RoleController::class);
    });

    // Permission Management routes
    Route::middleware('permission:manage_permissions')->group(function () {
        Route::resource('permissions', PermissionController::class);
    });

    // Organization Type Management routes
    Route::middleware('permission:manage_organization_types')->group(function () {
        Route::resource('organization-types', OrganizationTypeController::class);
    });

    // Organization Unit Management routes
    Route::middleware('permission:manage_organization_units')->group(function () {
        Route::resource('organization-units', OrganizationUnitController::class);
        
        // Member management routes
        Route::post('organization-units/{organization_unit}/members', [OrganizationUnitController::class, 'addMember'])
            ->name('organization-units.add-member');
        Route::delete('organization-units/{organization_unit}/members/{user}', [OrganizationUnitController::class, 'removeMember'])
            ->name('organization-units.remove-member');
        Route::patch('organization-units/{organization_unit}/head', [OrganizationUnitController::class, 'updateHead'])
            ->name('organization-units.update-head');
    });

    // Riwayat perubahan user
    Route::middleware('permission:view_user_history')->group(function () {
        Route::get('users/{user}/history', [UserController::class, 'history'])->name('users.history');
    });

    // SSO Client Management routes
    Route::middleware('permission:manage_sso_clients')->prefix('sso')->group(function () {
        Route::get('/clients', [SsoClientController::class, 'index'])->name('sso.clients.index');
        Route::get('/clients/create', [SsoClientController::class, 'create'])->name('sso.clients.create');
        Route::post('/clients', [SsoClientController::class, 'store'])->name('sso.clients.store');
        Route::delete('/clients/{clientId}', [SsoClientController::class, 'destroy'])->name('sso.clients.destroy');
        Route::get('/integration-guide', fn() => view('sso.integration-guide'))->name('sso.integration-guide');
    });

    // Signing Key Management routes
    Route::middleware('permission:manage_keys')->prefix('sso/keys')->name('sso.keys.')->group(function () {
        Route::get('/', [SsoKeysController::class, 'index'])->name('index');
        Route::post('/generate', [SsoKeysController::class, 'generate'])->name('generate');
        Route::post('/rotate', [SsoKeysController::class, 'rotate'])->name('rotate');
        Route::post('/{signingKey}/revoke', [SsoKeysController::class, 'revoke'])->name('revoke');
        Route::get('/{signingKey}/public', [SsoKeysController::class, 'publicKey'])->name('public');
    });

    // Audit Log routes
    Route::middleware('permission:view_audit_logs')->group(function () {
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit-logs.show');
    });

    // Sinkronisasi User routes
    Route::middleware('permission:manage_sync')->prefix('sso/sync')->name('sso.sync.')->group(function () {
        Route::get('/clients', [SsoSyncController::class, 'clients'])->name('clients.index');
        Route::put('/clients/{client}', [SsoSyncController::class, 'updateClient'])->name('clients.update');
        Route::get('/conflicts', [SsoSyncController::class, 'conflicts'])->name('conflicts.index');
        Route::post('/conflicts/batch-resolve', [SsoSyncController::class, 'batchResolveConflicts'])->name('conflicts.batchResolve');
        Route::post('/conflicts/resolve-all', [SsoSyncController::class, 'resolveAllConflicts'])->name('conflicts.resolveAll');
        Route::get('/conflicts/{conflict}', [SsoSyncController::class, 'showConflict'])->name('conflicts.show');
        Route::post('/conflicts/{conflict}/resolve', [SsoSyncController::class, 'resolveConflict'])->name('conflicts.resolve');
    });

});
