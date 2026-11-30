<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\TenantAreaController;
use App\Http\Controllers\TenantSsoController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'password'])->middleware('throttle:admin-login')->name('login.password');
Route::get('/login/mfa', [AuthController::class, 'showMfa'])->name('login.mfa');
Route::post('/login/mfa', [AuthController::class, 'verifyMfa'])->middleware('throttle:admin-mfa')->name('login.mfa.verify');
Route::get('/tenant/login', [TenantSsoController::class, 'showLogin'])->name('tenant.login');
Route::post('/tenant/sso/assertion', [TenantSsoController::class, 'consume'])->name('tenant.sso.consume');
Route::post('/tenant/logout', [TenantSsoController::class, 'logout'])->name('tenant.logout');
Route::prefix('tenant')->name('tenant.')->middleware('tenant.session')->group(function (): void {
    Route::get('/', [TenantAreaController::class, 'dashboard'])->name('dashboard');
    Route::get('/licenses', [TenantAreaController::class, 'licenses'])->name('licenses');
    Route::get('/licenses/create', [TenantAreaController::class, 'createLicense'])->name('licenses.create');
    Route::post('/licenses', [TenantAreaController::class, 'storeLicense'])->name('licenses.store');
    Route::post('/licenses/{licenseId}/action', [TenantAreaController::class, 'licenseAction'])->name('licenses.action');
    Route::get('/orders', [TenantAreaController::class, 'orders'])->name('orders');
    Route::get('/orders/create', [TenantAreaController::class, 'createOrder'])->name('orders.create');
    Route::post('/orders', [TenantAreaController::class, 'storeOrder'])->name('orders.store');
    Route::post('/orders/{orderId}/proof', [TenantAreaController::class, 'uploadProof'])->name('orders.proof');
});

Route::middleware(['auth'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::view('/guide', 'admin.guide')->name('guide');
        Route::get('/', [AdminController::class, 'dashboard'])->middleware('admin.permission:audit.view')->name('dashboard');
        Route::get('/companies', [AdminController::class, 'companies'])->middleware('admin.permission:tenant.manage')->name('companies');
        Route::get('/companies/create', [AdminController::class, 'createCompany'])->middleware('admin.permission:tenant.manage')->name('companies.create');
        Route::post('/companies', [AdminController::class, 'storeCompany'])->middleware('admin.permission:tenant.manage')->name('companies.store');
        Route::get('/companies/{companyId}', [AdminController::class, 'showCompany'])->middleware('admin.permission:tenant.manage')->name('companies.show');
        Route::post('/companies/{companyId}/verify', [AdminController::class, 'verifyCompany'])->middleware('admin.permission:tenant.manage')->name('companies.verify');
        Route::post('/companies/{companyId}/admins', [AdminController::class, 'bootstrapTenantAdmin'])->middleware('admin.permission:tenant.manage')->name('companies.admins.store');
        Route::post('/companies/{companyId}/instances', [AdminController::class, 'storeInstance'])->middleware('admin.permission:instance.manage')->name('instances.store');
        Route::post('/instances/{instanceId}/credential', [AdminController::class, 'rotateInstanceCredential'])->middleware('admin.permission:instance.manage')->name('instances.credential.rotate');
        Route::put('/instances/{instanceId}/ip', [AdminController::class, 'updateInstanceIp'])->middleware('admin.permission:instance.manage')->name('instances.ip.update');
        Route::post('/companies/{companyId}/entitlements', [AdminController::class, 'adjustEntitlement'])->middleware('admin.permission:entitlement.adjust')->name('entitlements.adjust');
        Route::get('/licenses', [AdminController::class, 'licenses'])->middleware('admin.permission:license.view')->name('licenses');
        Route::get('/licenses/create', [AdminController::class, 'createLicense'])->middleware('admin.permission:license.issue.direct')->name('licenses.create');
        Route::post('/licenses', [AdminController::class, 'storeLicense'])->middleware('admin.permission:license.issue.direct')->name('licenses.store');
        Route::post('/licenses/{licenseId}/action', [AdminController::class, 'changeLicense'])->middleware('admin.permission:license.manage')->name('licenses.action');
        Route::get('/orders', [AdminController::class, 'orders'])->middleware('admin.permission:payment.review')->name('orders');
        Route::get('/orders/create', [AdminController::class, 'createOrder'])->middleware('admin.permission:payment.review')->name('orders.create');
        Route::post('/orders', [AdminController::class, 'storeOrder'])->middleware('admin.permission:payment.review')->name('orders.store');
        Route::post('/orders/{orderId}/quote', [AdminController::class, 'quoteOrder'])->middleware('admin.permission:payment.review')->name('orders.quote');
        Route::post('/payments/{paymentId}/review', [AdminController::class, 'reviewPayment'])->middleware('admin.permission:payment.review')->name('payments.review');
        Route::get('/settings', [AdminController::class, 'settings'])->middleware('admin.permission:settings.manage')->name('settings');
        Route::put('/settings', [AdminController::class, 'updateSettings'])->middleware('admin.permission:settings.manage')->name('settings.update');
        Route::get('/audit', [AdminController::class, 'audit'])->middleware('admin.permission:audit.view')->name('audit');
    });
});
