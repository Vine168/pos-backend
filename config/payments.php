<?php

declare(strict_types=1);

use App\Services\Payments\Gateways\FakeGateway;
use App\Services\Payments\Gateways\PayWayGateway;

return [
    // Gateway used for KHQR payments: "payway" (ABA PayWay, real KHQR) or "fake" (dev/tests).
    'khqr_gateway' => env('PAYMENTS_KHQR_GATEWAY', 'fake'),

    // How long a KHQR code stays payable, and how often the server asks the provider.
    'khqr_ttl_minutes' => (int) env('PAYMENTS_KHQR_TTL_MINUTES', 5),
    'poll_interval_seconds' => (int) env('PAYMENTS_POLL_INTERVAL_SECONDS', 5),

    'gateways' => [
        // Development / test stand-in. Its QR codes are NOT real KHQR and cannot be paid by a bank app.
        'fake' => [
            'class' => FakeGateway::class,
            // Empty or unset = on everywhere except production.
            'enabled' => in_array(env('PAYMENTS_FAKE_ENABLED'), [null, ''], true)
                ? env('APP_ENV', 'production') !== 'production'
                : filter_var(env('PAYMENTS_FAKE_ENABLED'), FILTER_VALIDATE_BOOL),
            'webhook_secret' => env('PAYMENTS_FAKE_WEBHOOK_SECRET'),
        ],

        // ABA PayWay KHQR. Each shop connects its own merchant account in
        // Settings › Payments; the money never passes through the platform.
        'payway' => [
            'class' => PayWayGateway::class,
            'enabled' => filter_var(env('PAYWAY_ENABLED', true), FILTER_VALIDATE_BOOL),
            // https://checkout-sandbox.payway.com.kh (testing) or https://checkout.payway.com.kh (live)
            'base_url' => env('PAYWAY_BASE_URL', 'https://checkout-sandbox.payway.com.kh'),
            'qr_template' => env('PAYWAY_QR_TEMPLATE', 'template3_color'),
            // Testing only, ignored in production: shops without their own account
            // use the platform's sandbox account below.
            'use_platform_account' => filter_var(env('PAYWAY_USE_PLATFORM_ACCOUNT', false), FILTER_VALIDATE_BOOL),
            'merchant_id' => env('PAYWAY_MERCHANT_ID'),
            'api_key' => env('PAYWAY_API_KEY'),
        ],
    ],
];
