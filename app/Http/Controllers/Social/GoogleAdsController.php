<?php

namespace App\Http\Controllers\Social;

use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Exceptions\SocialOAuthException;
use App\Domain\Social\Models\ConnectedAccount;
use App\Domain\Social\Services\GoogleOAuthService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAdsController extends Controller
{
    public function __construct(protected GoogleOAuthService $oauthService) {}

    /**
     * Redirect the user to the Google consent page.
     */
    public function redirect(): RedirectResponse
    {
        if (! filled(config('services.google.client_id')) || ! filled(config('services.google.client_secret'))) {
            return redirect()->to('/admin/connected-accounts')
                ->with('error', 'Google OAuth is not configured. Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET.');
        }

        return Socialite::driver('google')
            ->scopes([
                'openid',
                'profile',
                'email',
                'https://www.googleapis.com/auth/adwords',
            ])
            ->with([
                'access_type' => 'offline',
                'prompt' => 'consent',
                'include_granted_scopes' => 'true',
            ])
            ->redirect();
    }

    /**
     * Handle the callback from Google, save tokens, list Ads customers via SDK.
     */
    public function callback(Request $request): RedirectResponse
    {
        $connectedAccountsUrl = '/admin/connected-accounts';

        if ($request->has('error')) {
            $description = $request->string('error_description')->toString()
                ?: $request->string('error')->toString();

            return redirect()->to($connectedAccountsUrl)
                ->with('error', 'Google authentication cancelled or failed: '.$description);
        }

        try {
            $googleUser = Socialite::driver('google')->user();

            $result = $this->oauthService->connectFromSocialite(
                user: $request->user(),
                googleUser: $googleUser,
            );

            $account = $result['account'];
            $customerIds = $result['customer_ids'];

            if (count($customerIds) !== 1) {
                session([
                    'google_ads_pending_account_id' => $account->id,
                    'google_ads_customer_ids' => $customerIds,
                ]);

                return redirect()->route('google.accounts.select')
                    ->with(
                        'success',
                        count($customerIds) > 1
                            ? 'Google account connected. Select the Google Ads customer to use.'
                            : 'Google account connected. No Ads customers were returned — enter a Customer ID manually or check your developer token / Ads access.'
                    );
            }

            return redirect()->to($connectedAccountsUrl)
                ->with('success', "Google Ads account [{$account->account_name}] connected successfully!");
        } catch (SocialOAuthException $e) {
            return redirect()->to($connectedAccountsUrl)
                ->with('error', 'Google Connection Error: '.$e->getMessage());
        } catch (Throwable $e) {
            Log::error('Google Ads OAuth Error: '.$e->getMessage(), [
                'exception' => $e::class,
            ]);

            return redirect()->to($connectedAccountsUrl)
                ->with('error', 'An error occurred while connecting to Google Ads.');
        }
    }

    /**
     * Persist the selected Google Ads customer_id on the connected account.
     */
    public function selectAccount(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'string'],
            'account_id' => ['nullable', 'integer'],
        ]);

        $accountQuery = ConnectedAccount::withoutGlobalScope(TenantScope::class)
            ->where('user_id', $request->user()->id)
            ->where('platform', 'google_ads');

        if (! empty($validated['account_id'])) {
            $accountQuery->whereKey($validated['account_id']);
        } elseif ($pendingId = session('google_ads_pending_account_id')) {
            $accountQuery->whereKey($pendingId);
        } else {
            $accountQuery->latest('id');
        }

        $account = $accountQuery->firstOrFail();

        try {
            $account = $this->oauthService->bindCustomerId($account, $validated['customer_id']);
        } catch (SocialOAuthException $e) {
            return redirect()->route('google.accounts.select')
                ->with('error', $e->getMessage());
        }

        session()->forget(['google_ads_pending_account_id', 'google_ads_customer_ids']);

        return redirect()->to('/admin/connected-accounts')
            ->with('success', "Google Ads account connection completed successfully! Customer {$account->platform_account_id} linked.");
    }
}
