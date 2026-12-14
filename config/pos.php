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
];
