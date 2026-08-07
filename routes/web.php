<?php

use App\Http\Controllers\Social\GoogleAdsController;
use App\Http\Controllers\Social\LinkedInOAuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Healthcheck must not depend on session/DB state (Dusk DatabaseMigrations drops tables).
Route::get('/ping', fn () => response()->json([
    'status' => 'ok',
    'timestamp' => now()->timestamp,
]))->withoutMiddleware([
    \Illuminate\Cookie\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
    \Illuminate\Routing\Middleware\SubstituteBindings::class,
]);

Route::middleware(['auth'])->group(function () {
    Route::get('/social/linkedin/redirect', [LinkedInOAuthController::class, 'redirect'])
        ->name('social.linkedin.redirect');

    Route::get('/social/linkedin/callback', [LinkedInOAuthController::class, 'callback'])
        ->name('social.linkedin.callback');

    Route::get('/social/google/redirect', [GoogleAdsController::class, 'redirect'])
        ->name('social.google.redirect');

    Route::get('/social/google/callback', [GoogleAdsController::class, 'callback'])
        ->name('social.google.callback');

    Route::post('/social/google/select-account', [GoogleAdsController::class, 'selectAccount'])
        ->name('social.google.select-account');

    // Alias used after OAuth when multiple Ads customers exist.
    Route::redirect('/google/accounts/select', '/admin/google-ads/select-account')
        ->name('google.accounts.select');
});
