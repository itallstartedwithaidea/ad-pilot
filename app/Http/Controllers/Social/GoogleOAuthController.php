<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * @deprecated Use GoogleAdsController (Socialite). Kept as a thin alias for old imports.
 */
class GoogleOAuthController extends Controller
{
    public function __construct(protected GoogleAdsController $googleAdsController) {}

    public function redirect(): RedirectResponse
    {
        return $this->googleAdsController->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        return $this->googleAdsController->callback($request);
    }
}
