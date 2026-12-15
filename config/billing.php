<?php

declare(strict_types=1);

return [
    // Billing dates (period starts, due dates) are calendar days in this time zone.
    'timezone' => env('BILLING_TIMEZONE', 'Asia/Phnom_Penh'),

    // An invoice is due this many days after it is issued (at the start of its period).
    'invoice_due_days' => (int) env('BILLING_INVOICE_DUE_DAYS', 7),

    // Past due for more than this many days: the shop is suspended until it pays.
    'grace_days' => (int) env('BILLING_GRACE_DAYS', 7),

    // Unpaid invoices are reminded on Telegram this many days after their due date.
    'reminder_days' => array_values(array_filter(array_map('intval', explode(',', (string) env('BILLING_REMINDER_DAYS', '1,3,7'))))),

    // Shown to shop owners on their subscription page (bank account, ABA number…).
    'payment_instructions' => env('BILLING_PAYMENT_INSTRUCTIONS'),
];
