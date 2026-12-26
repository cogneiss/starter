<?php

declare(strict_types=1);

use App\Http\Controllers\Api\CatalogueController;
use App\Http\Controllers\Api\ResourceController;
use App\Http\Controllers\Api\ResourceWriteController;
use App\Http\Middleware\ApplyRateTier;
use App\Http\Middleware\EnforceIdempotencyKey;
use App\Http\Middleware\EnforceOrganizationNetworkPolicy;
use App\Http\Middleware\EnforceTokenNetworkPolicy;
use App\Http\Middleware\EnsureOrganizationInGoodStanding;
use App\Http\Middleware\EnsureTokenMatchesOrganization;
use App\Http\Middleware\LogApiRequest;
use App\Http\Middleware\ThrottleFailedApiAuthentication;
use Illuminate\Support\Facades\Route;

/*
 * The API: three GET routes for every registered resource, and POST, PATCH and
 * DELETE for the ones that implement WritableResource (the controller answers
 * 405 for the rest). PUT and a POST to a record stay unrouted, so they are a
 * 405 before they reach a controller. Every request authenticates with a bearer
 * token, and EnsureTokenMatchesOrganization pins the request to the token's
 * organization — nothing in the request itself can move it.
 */
// LogApiRequest sits outside the network allowlist and ApplyRateTier so a
// blocked or throttled request is still a logged request.
Route::middleware([ThrottleFailedApiAuthentication::class, 'auth:sanctum', EnsureTokenMatchesOrganization::class, EnsureOrganizationInGoodStanding::class, LogApiRequest::class, EnforceOrganizationNetworkPolicy::class, EnforceTokenNetworkPolicy::class, ApplyRateTier::class])->group(function (): void {
    Route::get('/', CatalogueController::class)->name('api.catalogue');
    Route::get('{resource}', [ResourceController::class, 'index'])->name('api.resources.index');
    Route::get('{resource}/{id}', [ResourceController::class, 'show'])->name('api.resources.show');

    // Idempotency sits inside the pipeline above, so a replayed write is still authenticated, logged, allowlisted and throttled.
    // A registry key is plural kebab-case; the pattern also leaves every other path to whichever route claims it.
    $key = '[a-z][a-z0-9-]*';

    Route::middleware(EnforceIdempotencyKey::class)->group(function () use ($key): void {
        Route::post('{resource}', [ResourceWriteController::class, 'store'])->name('api.resources.store')->where('resource', $key);
        Route::patch('{resource}/{id}', [ResourceWriteController::class, 'update'])->name('api.resources.update')->where('resource', $key);
        Route::delete('{resource}/{id}', [ResourceWriteController::class, 'destroy'])->name('api.resources.destroy')->where('resource', $key);
    });
});
