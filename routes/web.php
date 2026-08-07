<?php

use App\Http\Controllers\Social\GoogleAdsController;
use App\Http\Controllers\Social\LinkedInOAuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/ping', fn () => response()->json([
    'status' => 'ok',
    'timestamp' => now()->timestamp,
]));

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
