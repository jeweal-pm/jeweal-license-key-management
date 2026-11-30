<?php

use App\Http\Controllers\Api\LicenseController;
use App\Http\Controllers\Api\TenantPortalController;
use Illuminate\Support\Facades\Route;

Route::get('/.well-known/license-keys.json', [LicenseController::class, 'publicKeys'])->middleware('throttle:license-api');

Route::prefix('v1')->middleware(['instance.auth', 'throttle:license-api'])->group(function (): void {
    Route::post('/licenses/lookup', [LicenseController::class, 'lookup']);
    Route::post('/licenses/activate', [LicenseController::class, 'activate'])->middleware('throttle:license-activate');
    Route::post('/licenses/refresh', [LicenseController::class, 'refresh']);

    Route::prefix('tenant')->middleware('tenant.assertion')->group(function (): void {
        Route::get('/entitlements', [TenantPortalController::class, 'balance']);
        Route::get('/licenses', [TenantPortalController::class, 'licenses']);
        Route::post('/licenses', [TenantPortalController::class, 'issue']);
        Route::post('/licenses/{licenseId}/replace-key', [TenantPortalController::class, 'reissue']);
        Route::post('/licenses/{licenseId}/revoke', [TenantPortalController::class, 'cancel']);
        Route::post('/licenses/{licenseId}/reassign', [TenantPortalController::class, 'reassign']);
        Route::get('/licenses/{licenseId}/key-delivery', [TenantPortalController::class, 'delivery']);
        Route::post('/orders', [TenantPortalController::class, 'requestOrder']);
        Route::post('/orders/{orderId}/payment-proofs', [TenantPortalController::class, 'uploadProof']);
    });
});
