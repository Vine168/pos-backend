<?php

declare(strict_types=1);

return [
    // Pairing codes shown in /office are valid this long (one use).
    'pairing_code_ttl_minutes' => (int) env('POS_PAIRING_CODE_TTL_MINUTES', 15),

    // Staff PIN login: lock a staff member after this many wrong PINs in a row.
    'pin_max_attempts' => (int) env('POS_PIN_MAX_ATTEMPTS', 5),
    'pin_lock_minutes' => (int) env('POS_PIN_LOCK_MINUTES', 5),

    // A staff session on a device ends after this long without activity.
    'staff_session_idle_hours' => (int) env('POS_STAFF_SESSION_IDLE_HOURS', 12),

    // Rate used for a brand-new tenant until the owner sets their own (sample in the design spec).
    'default_usd_to_khr' => (int) env('POS_DEFAULT_USD_TO_KHR', 4000),

    // Closing a shift with a total cash difference above this (USD cents) needs a note.
    'variance_note_threshold_usd_cents' => (int) env('POS_VARIANCE_NOTE_THRESHOLD_USD_CENTS', 100),

    // Kitchen screen: lines sent longer ago than this are no longer shown (forgotten tickets).
    'kitchen_ticket_hours' => (int) env('POS_KITCHEN_TICKET_HOURS', 12),

    // QR menu: orders a visitor (IP) / one QR code may place per 10 minutes.
    'qr_orders_per_client' => (int) env('POS_QR_ORDERS_PER_CLIENT', 5),
    'qr_orders_per_code' => (int) env('POS_QR_ORDERS_PER_CODE', 30),

    // One-time codes for owner sign-up / sign-in / password reset.
    // OTP_DRIVER lists senders, the first that supports a channel sends it:
    //   telegram = Telegram Gateway (Telegram channel), plasgate = PlasGate (SMS channel),
    //   log = writes codes to the log (development only; refused in production).
    //   E.g. production "telegram,plasgate", local "telegram,log".
    'otp' => [
        'driver' => env('OTP_DRIVER', 'log'),
        // From gateway.telegram.org › Account › API. sender = optional verified channel username.
        'telegram_gateway' => [
            'token' => env('TELEGRAM_GATEWAY_TOKEN'),
            'sender' => env('TELEGRAM_GATEWAY_SENDER'),
        ],
        // From cloud.plasgate.com › API keys; sender = the sender ID PlasGate registered (max 11).
        'plasgate' => [
            'base_url' => env('PLASGATE_BASE_URL', 'https://cloudapi.plasgate.com'),
            'private_key' => env('PLASGATE_PRIVATE_KEY'),
            'secret' => env('PLASGATE_SECRET'),
            'sender' => env('PLASGATE_SENDER'),
        ],
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 10),
        'resend_seconds' => (int) env('OTP_RESEND_SECONDS', 60),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'max_per_hour' => (int) env('OTP_MAX_PER_HOUR', 5),
        'max_per_ip_hour' => (int) env('OTP_MAX_PER_IP_HOUR', 20),
    ],

    // Plan a new self-signed-up shop starts on (its free trial); none = no subscription yet.
    'signup_plan' => env('POS_SIGNUP_PLAN'),

    // "Need help?" link in the setup wizard (e.g. https://t.me/yoursupport); hidden when empty.
    'support_url' => env('POS_SUPPORT_URL'),

    // Owner sign-in (office and device setup): wrong passwords before a pause, and the pause.
    'login_max_attempts' => (int) env('POS_LOGIN_MAX_ATTEMPTS', 5),
    'login_lock_minutes' => (int) env('POS_LOGIN_LOCK_MINUTES', 5),
];
