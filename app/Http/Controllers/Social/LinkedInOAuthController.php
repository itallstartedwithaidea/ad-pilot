<?php

namespace App\Http\Controllers\Social;

use App\Domain\Social\Exceptions\SocialOAuthException;
use App\Domain\Social\Services\LinkedInOAuthService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LinkedInOAuthController extends Controller
{
    public function __construct(protected LinkedInOAuthService $oauthService) {}

    public function redirect(): RedirectResponse
    {
        return redirect()->away($this->oauthService->getAuthorizationUrl());
    }

    public function callback(Request $request): RedirectResponse
    {
        $connectedAccountsUrl = '/admin/connected-accounts';

        if ($request->has('error')) {
            return redirect()->to($connectedAccountsUrl)
                ->with('error', 'LinkedIn authentication cancelled or failed.');
        }

        $code = $request->string('code')->toString();

        if ($code === '') {
            return redirect()->to($connectedAccountsUrl)
                ->with('error', 'LinkedIn Connection Error: Missing authorization code.');
        }

        try {
            $account = $this->oauthService->handleCallback(
                user: $request->user(),
                code: $code,
                state: $request->string('state')->toString() ?: null,
            );

            return redirect()->to($connectedAccountsUrl)
                ->with('success', "LinkedIn Account [{$account->account_name}] connected successfully!");
        } catch (SocialOAuthException $e) {
            return redirect()->to($connectedAccountsUrl)
                ->with('error', 'LinkedIn Connection Error: '.$e->getMessage());
        }
    }
}
