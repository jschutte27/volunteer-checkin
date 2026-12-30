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

    // Minutes credited to a visit closed by auto check-out (its real end time is unknown).
    'auto_checkout_credit_minutes' => (int) env('CHECKIN_AUTO_CHECKOUT_CREDIT_MINUTES', 60),

    // Volunteers may sign in with Google on their own phone (/me) to check in/out.
    'self_check_in_enabled' => (bool) env('CHECKIN_SELF_CHECK_IN_ENABLED', true),
    // Volunteers can also sign in at /me with a code emailed to them (needs email set up).
    'email_code_sign_in_enabled' => (bool) env('CHECKIN_EMAIL_CODE_SIGN_IN_ENABLED', true),
    // On /me, volunteers may fix the times of their recent check-ins and add ones they forgot.
    'self_edit' => [
        'enabled' => (bool) env('CHECKIN_SELF_EDIT_ENABLED', false),
        'days' => (int) env('CHECKIN_SELF_EDIT_DAYS', 7),
    ],

    // A volunteer saved without a badge code gets the next number from here up.
    'badges' => [
        'auto_number' => (bool) env('CHECKIN_AUTO_BADGE_NUMBERS', true),
        'start' => (int) env('CHECKIN_BADGE_NUMBER_START', 6000),
    ],

    'signup' => [
        'enabled' => (bool) env('CHECKIN_SIGNUP_ENABLED', true),
        'requires_approval' => (bool) env('CHECKIN_SIGNUP_REQUIRES_APPROVAL', true),
    ],

    'kiosk' => [
        'cookie' => 'kiosk_device',
        'token_ttl_days' => (int) env('KIOSK_TOKEN_TTL_DAYS', 30),
        'pairing_ttl_minutes' => (int) env('KIOSK_PAIRING_TTL_MINUTES', 10),
        // Seconds of inactivity before the kiosk returns to the start screen.
        'idle_reset_seconds' => (int) env('KIOSK_IDLE_RESET_SECONDS', 60),
        // How long the result ("Welcome", "Checked out") stays up before the start screen.
        'done_seconds' => (int) env('KIOSK_DONE_SECONDS', 6),

        // Feedback after check-in/out: a short tone and the browser's text-to-speech.
        'audio' => [
            'tones_enabled' => (bool) env('KIOSK_TONES_ENABLED', true),
            // Read the heading ("Welcome, Ana!") and/or the message out loud.
            // KIOSK_SPEECH_ENABLED (older) sets both.
            'speak_title' => (bool) env('KIOSK_SPEAK_HEADING', env('KIOSK_SPEECH_ENABLED', true)),
            'speak_message' => (bool) env('KIOSK_SPEAK_MESSAGE', env('KIOSK_SPEECH_ENABLED', true)),
            'volume_percent' => (int) env('KIOSK_AUDIO_VOLUME', 80),
            'speech_rate_percent' => (int) env('KIOSK_SPEECH_RATE', 100),
        ],
    ],

];
