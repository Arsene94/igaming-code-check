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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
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

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'translation_model' => env('OPENAI_TRANSLATION_MODEL', 'gpt-4o-mini'),
        'car_content_model' => env('OPENAI_CAR_CONTENT_MODEL', 'gpt-4o-mini'),
        'timeout' => env('OPENAI_TIMEOUT', 30),
    ],

    'whatsapp' => [
        'enabled' => env('META_WHATSAPP_ENABLED', false),
        'token' => env('META_WHATSAPP_TOKEN'),
        'business_account_id' => env('META_WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'phone_number_id' => env('META_WHATSAPP_PHONE_NUMBER_ID'),
        'recipient' => env('META_WHATSAPP_RECIPIENT'),
        'template' => env('META_WHATSAPP_TEMPLATE', 'geo_booked_car'),
        'language_code' => env('META_WHATSAPP_LANGUAGE', 'ro'),
        'api_version' => env('META_WHATSAPP_API_VERSION', 'v21.0'),
    ],

    'tiktok' => [
        'access_token' => env('TIKTOK_ACCESS_TOKEN'),
        'advertiser_id' => env('TIKTOK_ADVERTISER_ID'),
    ],

    'predictive' => [
        'modest_budget_ceiling' => (float) env('PREDICTIVE_MODEST_BUDGET', 25000),
        'high_utilization_threshold' => (float) env('PREDICTIVE_HIGH_UTILIZATION', 0.65),
        'low_utilization_threshold' => (float) env('PREDICTIVE_LOW_UTILIZATION', 0.35),
        'demand_confidence_floor' => (float) env('PREDICTIVE_CONFIDENCE_FLOOR', 0.9),
        'market_factors' => [
            'default' => [
                'flight_price_index' => (float) env('PREDICTIVE_FLIGHT_PRICE_INDEX', 1.05),
                'competition_index' => (float) env('PREDICTIVE_COMPETITION_INDEX', 0.95),
                'economic_index' => (float) env('PREDICTIVE_ECONOMIC_INDEX', 1.02),
                'price_sensitivity_index' => (float) env('PREDICTIVE_PRICE_SENSITIVITY_INDEX', 1.0),
            ],
            'economic' => [
                'flight_price_index' => 1.08,
                'competition_index' => 0.92,
                'economic_index' => 1.05,
                'price_sensitivity_index' => 1.04,
            ],
            'standard' => [
                'flight_price_index' => 1.04,
                'competition_index' => 1.0,
                'economic_index' => 1.01,
                'price_sensitivity_index' => 1.02,
            ],
            'premium' => [
                'flight_price_index' => 1.0,
                'competition_index' => 0.9,
                'economic_index' => 1.08,
                'price_sensitivity_index' => 0.88,
            ],
            'suv' => [
                'flight_price_index' => 1.03,
                'competition_index' => 0.97,
                'economic_index' => 1.04,
                'price_sensitivity_index' => 0.95,
            ],
        ],
    ],

];
