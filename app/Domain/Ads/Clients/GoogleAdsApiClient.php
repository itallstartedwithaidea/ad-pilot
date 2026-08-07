<?php

namespace App\Domain\Ads\Clients;

use Google\Ads\GoogleAds\Lib\OAuth2TokenBuilder;
use Google\Ads\GoogleAds\Lib\V25\GoogleAdsClient;
use Google\Ads\GoogleAds\Lib\V25\GoogleAdsClientBuilder;
use Google\Ads\GoogleAds\V25\Services\ListAccessibleCustomersRequest;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Thin factory around the official googleads/google-ads-php SDK.
 */
class GoogleAdsApiClient
{
    public function buildClient(string $refreshToken, ?string $loginCustomerId = null): GoogleAdsClient
    {
        $oAuth2Credential = (new OAuth2TokenBuilder)
            ->withClientId((string) config('services.google.client_id'))
            ->withClientSecret((string) config('services.google.client_secret'))
            ->withRefreshToken($refreshToken)
            ->build();

        $builder = (new GoogleAdsClientBuilder)
            ->withDeveloperToken((string) $this->developerToken())
            ->withOAuth2Credential($oAuth2Credential)
            // Sail/local PHP typically lacks the grpc extension.
            ->withTransport('rest');

        if (filled($loginCustomerId)) {
            $builder->withLoginCustomerId((int) preg_replace('/\D+/', '', $loginCustomerId));
        }

        return $builder->build();
    }

    /**
     * Retrieve accessible Google Ads customer IDs for a refresh token.
     *
     * @return list<string>
     */
    public function getAccessibleCustomers(string $refreshToken): array
    {
        if (! filled($this->developerToken())) {
            Log::warning('Google Ads developer token missing; cannot list accessible customers.');

            return [];
        }

        if (! filled(config('services.google.client_id')) || ! filled(config('services.google.client_secret'))) {
            Log::warning('Google OAuth client credentials missing; cannot list accessible customers.');

            return [];
        }

        try {
            $client = $this->buildClient($refreshToken);
            $response = $client
                ->getCustomerServiceClient()
                ->listAccessibleCustomers(new ListAccessibleCustomersRequest);

            $accountIds = [];
            foreach ($response->getResourceNames() as $resourceName) {
                $accountIds[] = str_replace('customers/', '', (string) $resourceName);
            }

            return array_values(array_unique(array_filter($accountIds)));
        } catch (Throwable $e) {
            Log::error('Google Ads listAccessibleCustomers failed: '.$e->getMessage(), [
                'exception' => $e::class,
            ]);

            return [];
        }
    }

    private function developerToken(): ?string
    {
        $token = config('services.google.developer_token')
            ?: config('services.google_ads.developer_token');

        return filled($token) ? (string) $token : null;
    }
}
