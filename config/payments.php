<?php

declare(strict_types=1);

use App\Services\Payments\Gateways\FakeGateway;

return [
    // Gateway used for KHQR payments. Only "fake" exists until a real provider is
    // integrated from its official documentation (see docs/decisions.md, Phase 3).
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
    ],
];
