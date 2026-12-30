<?php

namespace App\Support;

/**
 * Check-in behaviour, edited under Admin → Settings → Check-in.
 * Values saved there win; config/checkin.php (env) supplies the defaults.
 */
class CheckInSettings
{
    /**
     * Numbers: key => [config path, label, help, min, max, unit, section]
     */
    public const FIELDS = [
        'auto_checkout_minutes' => ['checkin.auto_checkout_minutes', 'Auto check-out after', 'Visits still open after this long are closed by the auto check-out job.', 30, 2880, 'minutes'],
        'auto_checkout_credit_minutes' => ['checkin.auto_checkout_credit_minutes', 'Time credited for an auto check-out', 'The real leaving time is unknown, so the visit counts this long. Admins can correct it.', 0, 1440, 'minutes'],
        'kiosk_token_ttl_days' => ['checkin.kiosk.token_ttl_days', 'Kiosk stays paired without use for', 'A kiosk that is not used for this long must be paired again.', 1, 365, 'days'],
        'kiosk_pairing_ttl_minutes' => ['checkin.kiosk.pairing_ttl_minutes', 'Pairing QR code valid for', 'How long a kiosk pairing QR code can be approved.', 2, 60, 'minutes'],
        'kiosk_idle_reset_seconds' => ['checkin.kiosk.idle_reset_seconds', 'Kiosk returns to start after', 'Idle time before the kiosk clears the screen for the next person.', 15, 600, 'seconds'],
        'kiosk_done_seconds' => ['checkin.kiosk.done_seconds', 'Result screen shows for', 'How long the kiosk shows "Welcome" or "Checked out" before returning to the start screen. Done (or Enter) returns sooner. Allow time for a long message to be read out.', 2, 120, 'seconds'],
        'self_edit_days' => ['checkin.self_edit.days', 'Volunteers can fix check-ins from the last', 'How far back volunteers can change or add their own check-ins.', 1, 90, 'days', 'self'],
        'badge_number_start' => ['checkin.badges.start', 'Badge numbers start at', 'The first number handed out. Later volunteers get one more than the highest numeric badge code at or above it.', 1, 999999999, '', 'badges'],
        'kiosk_audio_volume' => ['checkin.kiosk.audio.volume_percent', 'Volume', 'Volume of the tones and the spoken message.', 0, 100, '%', 'audio'],
        'kiosk_speech_rate' => ['checkin.kiosk.audio.speech_rate_percent', 'Speaking speed', '100% is normal speed.', 50, 200, '%', 'audio'],
    ];

    /**
     * On/off switches: key => [config path, label, help, section]
     */
    public const TOGGLES = [
        'auto_badge_numbers' => ['checkin.badges.auto_number', 'Number badges automatically', 'A volunteer saved without a badge code (added by staff, signed up on the kiosk, or imported) gets the next free number.', 'badges'],
        'kiosk_signup_enabled' => ['checkin.signup.enabled', 'Let new volunteers sign up on the kiosk', 'Shows a "New here? Sign up" button on the kiosk start screen.', 'signup'],
        'signup_requires_approval' => ['checkin.signup.requires_approval', 'New sign-ups need approval', 'A new volunteer can check in once straight away. After that they need an admin to approve them (Volunteers → Waiting for approval).', 'signup'],
        'self_check_in_enabled' => ['checkin.self_check_in_enabled', 'Let volunteers sign in and check in themselves', 'Volunteers sign in at /me with Google or an email code, using the email on their volunteer record, then check in or out.', 'self'],
        'email_code_sign_in_enabled' => ['checkin.email_code_sign_in_enabled', 'Allow sign-in with email code', 'Besides Google, volunteers can type their email and get a one-time 6-digit code. Works with any email provider. Needs email set up under Settings → Email.', 'self'],
        'self_edit_enabled' => ['checkin.self_edit.enabled', 'Let volunteers fix their recent check-ins', 'On /me, volunteers can change the ministry and times of their recent check-ins, and add one they forgot to record. Changed and added check-ins are marked on the Check-ins list.', 'self'],
        'kiosk_tones_enabled' => ['checkin.kiosk.audio.tones_enabled', 'Play a tone', 'A short chime after check-in or check-out (a lower one if screening fails).', 'audio'],
        'kiosk_speak_title' => ['checkin.kiosk.audio.speak_title', 'Read the heading out loud', "For example \"Welcome, Ana!\". Uses the kiosk browser's built-in text-to-speech; the voice depends on the device.", 'audio'],
        'kiosk_speak_message' => ['checkin.kiosk.audio.speak_message', 'Read the message out loud', 'For example "You\'re checked in to Food Pantry…", or why screening failed.', 'audio'],
    ];

    /**
     * Messages shown (and spoken) after checking in or out: key => [label, default, max length].
     * Placeholders: {first_name}, {last_name}, {name}, {ministry}.
     */
    public const MESSAGES = [
        'checkin_title' => ['Check-in heading', 'Welcome, {first_name}!', 120],
        'checkin_message' => ['Check-in message', "You're checked in to {ministry}. Thank you for being here!", 500],
        'checkout_title' => ['Check-out heading', 'Checked out', 120],
        'checkout_message' => ['Check-out message', 'Thanks for serving today, {first_name}!', 500],
    ];

    public const PLACEHOLDERS = ['{first_name}', '{last_name}', '{name}', '{ministry}'];

    public function __construct(private Settings $settings) {}

    /** The saved text for a message, or null when the default is used. */
    public function customMessage(string $key): ?string
    {
        $stored = trim((string) $this->settings->get('checkin.'.$key));

        return $stored === '' ? null : $stored;
    }

    public function setMessage(string $key, ?string $value): void
    {
        $value = trim((string) $value);
        $this->settings->set('checkin.'.$key, $value === '' ? null : $value);
    }

    /**
     * A message with its placeholders filled in.
     *
     * @param  array{first_name?: ?string, last_name?: ?string, ministry?: ?string}  $values
     */
    public function message(string $key, array $values): string
    {
        $first = (string) ($values['first_name'] ?? '');
        $last = (string) ($values['last_name'] ?? '');

        $text = strtr($this->customMessage($key) ?? self::MESSAGES[$key][1], [
            '{first_name}' => $first,
            '{last_name}' => $last,
            '{name}' => trim("{$first} {$last}"),
            '{ministry}' => (string) ($values['ministry'] ?? ''),
        ]);

        // Tidy up after an empty placeholder, e.g. "Welcome, !".
        return trim(preg_replace(['/\s+([,.!?])/u', '/[,;:]([.!?])/u', '/\s{2,}/u'], ['$1', '$1', ' '], $text));
    }

    public function get(string $key): int
    {
        [$configPath] = self::FIELDS[$key];
        $stored = $this->settings->get('checkin.'.$key);

        return $stored !== null && is_numeric($stored) ? (int) $stored : (int) config($configPath);
    }

    public function default(string $key): int
    {
        return (int) config(self::FIELDS[$key][0]);
    }

    public function set(string $key, ?int $value): void
    {
        $this->settings->set('checkin.'.$key, $value === null ? null : (string) $value);
    }

    /** Toggles that replaced an older one: until saved, they follow its saved value. */
    private const REPLACED = [
        'kiosk_speak_title' => 'kiosk_speech_enabled',
        'kiosk_speak_message' => 'kiosk_speech_enabled',
    ];

    public function enabled(string $key): bool
    {
        $stored = $this->settings->get('checkin.'.$key);
        if ($stored === null && isset(self::REPLACED[$key])) {
            $stored = $this->settings->get('checkin.'.self::REPLACED[$key]);
        }

        return $stored !== null ? $stored === '1' : (bool) config(self::TOGGLES[$key][0]);
    }

    public function setEnabled(string $key, ?bool $value): void
    {
        $this->settings->set('checkin.'.$key, $value === null ? null : ($value ? '1' : '0'));
    }

    /**
     * Audio settings handed to the kiosk's JavaScript.
     *
     * @return array{tones: bool, speech: bool, volume: float, rate: float}
     */
    public function kioskAudio(): array
    {
        return [
            'tones' => $this->enabled('kiosk_tones_enabled'),
            'speech' => $this->enabled('kiosk_speak_title') || $this->enabled('kiosk_speak_message'),
            'volume' => $this->get('kiosk_audio_volume') / 100,
            'rate' => $this->get('kiosk_speech_rate') / 100,
        ];
    }

    /** What the kiosk reads out after check-in or out, per the two speech switches. */
    public function spokenText(string $title, string $message): string
    {
        $title = $this->enabled('kiosk_speak_title') ? trim($title) : '';
        $message = $this->enabled('kiosk_speak_message') ? trim($message) : '';

        if ($title === '' || $message === '') {
            return $title.$message;
        }

        // A pause between the two: add a full stop unless the heading ends a sentence.
        return (preg_match('/[.!?]$/u', $title) ? $title : $title.'.').' '.$message;
    }

    public function autoCheckoutMinutes(): int { return $this->get('auto_checkout_minutes'); }

    public function autoCheckoutCreditMinutes(): int { return $this->get('auto_checkout_credit_minutes'); }

    public function kioskTokenTtlDays(): int { return $this->get('kiosk_token_ttl_days'); }

    public function kioskPairingTtlMinutes(): int { return $this->get('kiosk_pairing_ttl_minutes'); }

    public function kioskIdleResetSeconds(): int { return $this->get('kiosk_idle_reset_seconds'); }

    public function kioskDoneSeconds(): int { return $this->get('kiosk_done_seconds'); }

    public function autoBadgeNumbers(): bool { return $this->enabled('auto_badge_numbers'); }

    public function selfEditEnabled(): bool { return $this->enabled('self_edit_enabled'); }

    public function selfEditDays(): int { return $this->get('self_edit_days'); }

    public function badgeNumberStart(): int { return $this->get('badge_number_start'); }
}
