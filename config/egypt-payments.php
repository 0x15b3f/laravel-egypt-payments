<?php

return [
    /*
    | Default gateway used when none is passed explicitly.
    */
    'default' => env('EGYPT_PAYMENTS_GATEWAY', 'paymob'),

    'currency' => env('EGYPT_PAYMENTS_CURRENCY', 'EGP'),

    'http' => [
        'timeout' => env('EGYPT_PAYMENTS_TIMEOUT', 30),
        'connect_timeout' => env('EGYPT_PAYMENTS_CONNECT_TIMEOUT', 10),
    ],

    /*
    | Webhooks. One route handles every gateway: POST /{route}/{gateway}
    */
    'webhooks' => [
        'enabled' => env('EGYPT_PAYMENTS_WEBHOOKS', true),
        'route' => env('EGYPT_PAYMENTS_WEBHOOK_ROUTE', 'egypt-payments/webhook'),
        'middleware' => [],
    ],

    'gateways' => [

        'paymob' => [
            'secret_key' => env('PAYMOB_SECRET_KEY'),
            'public_key' => env('PAYMOB_PUBLIC_KEY'),
            'api_key' => env('PAYMOB_API_KEY'),
            'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
            // Integration IDs from the Paymob dashboard, per payment method.
            'integration_ids' => [
                'card' => env('PAYMOB_INTEGRATION_ID_CARD'),
                'wallet' => env('PAYMOB_INTEGRATION_ID_WALLET'),
                'bnpl' => env('PAYMOB_INTEGRATION_ID_BNPL'),
                'kiosk' => env('PAYMOB_INTEGRATION_ID_KIOSK'),
            ],
            'base_url' => env('PAYMOB_BASE_URL', 'https://accept.paymob.com'),
            // eg | uae | ksa | om
            'checkout_url' => env('PAYMOB_CHECKOUT_URL', 'https://eg.checkout.paymob.com'),
        ],

        'fawry' => [
            'merchant_code' => env('FAWRY_MERCHANT_CODE'),
            'secure_key' => env('FAWRY_SECURE_KEY'),
            'sandbox' => env('FAWRY_SANDBOX', true),
            'base_url' => env('FAWRY_BASE_URL'),
            'language' => env('FAWRY_LANGUAGE', 'en-gb'),
            // PAYATFAWRY (reference number) | CARD | WALLET | VALU
            'payment_method' => env('FAWRY_PAYMENT_METHOD', 'PAYATFAWRY'),
        ],

        'kashier' => [
            'merchant_id' => env('KASHIER_MERCHANT_ID'),
            'api_key' => env('KASHIER_API_KEY'),
            'secret_key' => env('KASHIER_SECRET_KEY'),
            'sandbox' => env('KASHIER_SANDBOX', true),
            'display' => env('KASHIER_DISPLAY', 'en'),
        ],

        'geidea' => [
            'public_key' => env('GEIDEA_PUBLIC_KEY'),
            'api_password' => env('GEIDEA_API_PASSWORD'),
            // egypt | ksa | uae
            'region' => env('GEIDEA_REGION', 'egypt'),
            'base_url' => env('GEIDEA_BASE_URL'),
            // Hosted payment page base, taken from your Geidea HPP setup.
            'hpp_url' => env('GEIDEA_HPP_URL'),
            'callback_url' => env('GEIDEA_CALLBACK_URL'),
            'return_url' => env('GEIDEA_RETURN_URL'),
            'language' => env('GEIDEA_LANGUAGE', 'en'),
        ],

        'stripe' => [
            'secret' => env('STRIPE_SECRET'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
            'base_url' => env('STRIPE_BASE_URL', 'https://api.stripe.com'),
            // Only for merchants whose legal entity is outside Egypt: Stripe does not onboard Egyptian businesses.
            'currency' => env('STRIPE_CURRENCY', 'EGP'),
        ],

        'fake' => [
            'secret' => env('EGYPT_PAYMENTS_FAKE_SECRET', 'fake-secret'),
        ],
    ],
];
