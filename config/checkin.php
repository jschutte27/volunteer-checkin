<?php

return [

    /*
    | Google accounts allowed into the admin panel. Checked on every request,
    | so removing an address takes effect immediately.
    */
    'admin_emails' => array_values(array_filter(array_map(
        fn (string $email) => strtolower(trim($email)),
        explode(',', (string) env('ADMIN_EMAILS', '')),
    ))),

    // Open visits older than this are closed by the auto check-out job (legacy: 620).
    'auto_checkout_minutes' => (int) env('CHECKIN_AUTO_CHECKOUT_MINUTES', 620),

    'kiosk' => [
        'cookie' => 'kiosk_device',
        'token_ttl_days' => (int) env('KIOSK_TOKEN_TTL_DAYS', 30),
        'pairing_ttl_minutes' => (int) env('KIOSK_PAIRING_TTL_MINUTES', 10),
        // Seconds of inactivity before the kiosk returns to the start screen.
        'idle_reset_seconds' => (int) env('KIOSK_IDLE_RESET_SECONDS', 60),
    ],

];
