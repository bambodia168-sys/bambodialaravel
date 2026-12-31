<?php

use App\Http\Controllers\Api\AccountApiController;
use App\Http\Controllers\Api\ListingApiController;
use App\Http\Controllers\Api\ProductLicenseApiController;
use App\Http\Controllers\Api\ProductUpdateApiController;
use App\Http\Controllers\CommercePaymentController;
use Illuminate\Support\Facades\Route;

Route::post('/commerce/webhooks/{provider}', [CommercePaymentController::class, 'webhook'])
    ->where('provider', 'stripe|paypal|baray')->middleware('throttle:180,1')->name('commerce.webhook');

// Honggua trial service is disabled until deliberately configured; no commerce setting changes.
Route::post('/v1/honggua/trial', \App\Http\Controllers\Api\HongguaTrialController::class)
    ->middleware('throttle:10,1,honggua-trial:')->name('api.v1.honggua.trial');

Route::prefix('v1')->middleware('throttle:30,1')->group(function (): void {
    // External installed scripts send the bearer license secret in POST body over HTTPS.
    // Neither activation nor validation creates purchase records or paid entitlements.
    Route::post('/licenses/activate', [ProductLicenseApiController::class,'activate'])
        ->middleware('throttle:12,1')->name('api.v1.licenses.activate');
    Route::post('/licenses/validate', [ProductLicenseApiController::class,'validateInstallation'])
        ->middleware('throttle:30,1')->name('api.v1.licenses.validate');
    Route::post('/licenses/device/activate', [ProductUpdateApiController::class,'activateDevice'])
        ->middleware('throttle:12,1,device-activate:')->name('api.v1.licenses.device.activate');
    Route::post('/licenses/device/validate', [ProductUpdateApiController::class,'validateDevice'])
        ->name('api.v1.licenses.device.validate');
    Route::post('/licenses/device/deactivate', [ProductUpdateApiController::class,'deactivateDevice'])
        ->middleware('throttle:6,1,device-deactivate:')->name('api.v1.licenses.device.deactivate');
    Route::post('/product-updates/check', [ProductUpdateApiController::class,'check'])
        ->name('api.v1.product-updates.check');
    Route::get('/product-updates/{release}/download', [ProductUpdateApiController::class,'download'])
        ->whereNumber('release')->middleware('throttle:10,1,product-update-download:')->name('api.v1.product-updates.download');
    Route::get('/account', [AccountApiController::class, 'show'])
        ->middleware('api.token:account.read')->name('api.v1.account');
    Route::get('/listings', [ListingApiController::class, 'index'])
        ->middleware('api.token:listings.read')->name('api.v1.listings');
    Route::prefix('project-tracking')->name('api.v1.project-tracking.')->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'index'])
            ->middleware('api.token:projects.read')->name('index');
        Route::get('/{reference}', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'show'])
            ->where('reference', \App\Support\OrderReference::ROUTE)->middleware('api.token:projects.read')->name('show');
        Route::prefix('{reference}')->where(['reference'=>\App\Support\OrderReference::ROUTE])->middleware(['api.token:projects.write','throttle:20,1,tracking-api-write:'])->group(function (): void {
            Route::post('/record', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'store'])->name('store');
            Route::patch('/record', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'update'])->name('update');
            Route::delete('/record', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'archive'])->name('archive');
            Route::patch('/record/restore', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'restore'])->name('restore');
            Route::post('/tasks', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'storeTask'])->name('tasks.store');
            Route::patch('/tasks/{task}', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'updateTask'])->whereNumber('task')->name('tasks.update');
            Route::delete('/tasks/{task}', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'destroyTask'])->whereNumber('task')->name('tasks.destroy');
            Route::post('/resources', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'storeResource'])->name('resources.store');
            Route::patch('/resources/{resource}', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'updateResource'])->whereNumber('resource')->name('resources.update');
            Route::delete('/resources/{resource}', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'destroyResource'])->whereNumber('resource')->name('resources.destroy');
            Route::post('/notifications', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'notify'])->middleware('throttle:5,1,tracking-api-notice:')->name('notify');
        });
    });
});
