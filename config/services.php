<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ai' => [
        'primary_driver' => env('AI_PRIMARY_DRIVER', 'openrouter'),
        'openrouter' => [
            'api_key' => env('OPENROUTER_API_KEY'),
            'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
            'default_model' => env('OPENROUTER_DEFAULT_MODEL', 'openai/gpt-oss-20b:free'),
        ],
        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'default_model' => env('ANTHROPIC_DEFAULT_MODEL', 'claude-3-5-sonnet-20241022'),
        ],
    ],

    // Alias used by App\Domain\AI\Services\OpenRouterService
    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),
        'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
        'default_model' => env('OPENROUTER_DEFAULT_MODEL', 'openai/gpt-oss-20b:free'),
    ],

    'linkedin' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'redirect_uri' => env('LINKEDIN_REDIRECT_URI', 'http://localhost:8081/social/linkedin/callback'),
        'sandbox_enabled' => env('LINKEDIN_SANDBOX_ENABLED', false),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        // Prefer GOOGLE_REDIRECT_URI; `redirect` alias kept for Socialite-style configs.
        'redirect_uri' => env('GOOGLE_REDIRECT_URI', env('APP_URL', 'http://localhost:8081').'/social/google/callback'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL', 'http://localhost:8081').'/social/google/callback'),
        'developer_token' => env('GOOGLE_ADS_DEVELOPER_TOKEN'),
    ],

    'x' => [
        'sandbox_enabled' => env('X_SANDBOX_ENABLED', true),
    ],

    'youtube' => [
        'sandbox_enabled' => env('YOUTUBE_SANDBOX_ENABLED', true),
    ],

    'google_ads' => [
        'sandbox_enabled' => env('GOOGLE_ADS_SANDBOX_ENABLED', true),
        // Prefer nested google.developer_token; keep env fallback for drivers.
        'developer_token' => env('GOOGLE_ADS_DEVELOPER_TOKEN'),
    ],

    'snapchat_ads' => [
        'sandbox_enabled' => env('SNAPCHAT_ADS_SANDBOX_ENABLED', true),
    ],

    'tiktok_ads' => [
        'sandbox_enabled' => env('TIKTOK_ADS_SANDBOX_ENABLED', true),
    ],

    'ads' => [
        'guardrail_min_roas' => env('ADS_GUARDRAIL_MIN_ROAS', 1.00),
        'guardrail_max_cpa' => env('ADS_GUARDRAIL_MAX_CPA', 50.00),
        'guardrail_min_spend' => env('ADS_GUARDRAIL_MIN_SPEND', 50.00),
        'guardrail_cooldown_hours' => env('ADS_GUARDRAIL_COOLDOWN_HOURS', 6),
    ],

];
