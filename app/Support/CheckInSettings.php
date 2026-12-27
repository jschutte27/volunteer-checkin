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
        'kiosk_audio_volume' => ['checkin.kiosk.audio.volume_percent', 'Volume', 'Volume of the tones and the spoken message.', 0, 100, '%', 'audio'],
        'kiosk_speech_rate' => ['checkin.kiosk.audio.speech_rate_percent', 'Speaking speed', '100% is normal speed.', 50, 200, '%', 'audio'],
    ];

    /**
     * On/off switches: key => [config path, label, help, section]
     */
    public const TOGGLES = [
        'kiosk_signup_enabled' => ['checkin.signup.enabled', 'Let new volunteers sign up on the kiosk', 'Shows a "New here? Sign up" button on the kiosk start screen.', 'signup'],
        'signup_requires_approval' => ['checkin.signup.requires_approval', 'New sign-ups need approval', 'A new volunteer can check in once straight away. After that they need an admin to approve them (Volunteers → Waiting for approval).', 'signup'],
        'self_check_in_enabled' => ['checkin.self_check_in_enabled', 'Let volunteers sign in and check in themselves', 'Volunteers sign in at /me with Google or an email code, using the email on their volunteer record, then check in or out.', 'self'],
        'email_code_sign_in_enabled' => ['checkin.email_code_sign_in_enabled', 'Allow sign-in with email code', 'Besides Google, volunteers can type their email and get a one-time 6-digit code. Works with any email provider. Needs email set up under Settings → Email.', 'self'],
        'kiosk_tones_enabled' => ['checkin.kiosk.audio.tones_enabled', 'Play a tone', 'A short chime after check-in or check-out (a lower one if screening fails).', 'audio'],
        'kiosk_speech_enabled' => ['checkin.kiosk.audio.speech_enabled', 'Read the result out loud', "Uses the kiosk browser's built-in text-to-speech. The voice depends on the device.", 'audio'],
    ];

    public function __construct(private Settings $settings) {}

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

    public function enabled(string $key): bool
    {
        $stored = $this->settings->get('checkin.'.$key);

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
            'speech' => $this->enabled('kiosk_speech_enabled'),
            'volume' => $this->get('kiosk_audio_volume') / 100,
            'rate' => $this->get('kiosk_speech_rate') / 100,
        ];
    }

    public function autoCheckoutMinutes(): int { return $this->get('auto_checkout_minutes'); }

    public function autoCheckoutCreditMinutes(): int { return $this->get('auto_checkout_credit_minutes'); }

    public function kioskTokenTtlDays(): int { return $this->get('kiosk_token_ttl_days'); }

    public function kioskPairingTtlMinutes(): int { return $this->get('kiosk_pairing_ttl_minutes'); }

    public function kioskIdleResetSeconds(): int { return $this->get('kiosk_idle_reset_seconds'); }
}
