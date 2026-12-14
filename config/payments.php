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
            'enabled' => (bool) env('PAYMENTS_FAKE_ENABLED', env('APP_ENV', 'production') !== 'production'),
            'webhook_secret' => env('PAYMENTS_FAKE_WEBHOOK_SECRET'),
        ],
    ],
];
