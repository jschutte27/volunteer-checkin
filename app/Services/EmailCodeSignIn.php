<?php

namespace App\Services;

use App\Mail\VolunteerSignInCode;
use App\Models\Volunteer;
use App\Models\VolunteerLoginCode;
use App\Support\CheckInSettings;
use App\Support\MailSettings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * "Email me a code" sign-in for volunteers.
 *
 * A 6-digit code has a million possibilities. Guessing is limited to 5 tries
 * per code and MAX_FAILURES_PER_DAY wrong codes per email per day (after that,
 * code sign-in is paused for that email for a day; Google still works), so a
 * year of constant guessing has well under a 1% chance against one volunteer.
 * Codes expire after 10 minutes and only an HMAC (keyed with APP_KEY) is stored.
 */
class EmailCodeSignIn
{
    public const DIGITS = 6;

    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const MAX_FAILURES_PER_DAY = 15;

    public function __construct(private CheckInSettings $settings, private MailSettings $mail) {}

    public function available(): bool
    {
        return $this->settings->enabled('self_check_in_enabled')
            && $this->settings->enabled('email_code_sign_in_enabled')
            && $this->mail->canSend();
    }

    /**
     * Email a code if the address belongs to an active volunteer. Callers must
     * respond the same way either way so the form can't be used to find out who
     * volunteers here. Returns false only when rate limited.
     */
    public function send(string $email, ?string $ip): bool
    {
        $email = strtolower(trim($email));

        if ($this->lockedOut($email)) {
            return false;
        }

        foreach (['email:'.sha1($email) => 5, 'ip:'.$ip => 20] as $key => $perHour) {
            if (RateLimiter::tooManyAttempts('code-send:'.$key, $perHour)) {
                return false;
            }
        }
        RateLimiter::hit('code-send:email:'.sha1($email), 3600);
        RateLimiter::hit('code-send:ip:'.$ip, 3600);

        if (Volunteer::idsForEmail($email)->isEmpty()) {
            return true;
        }

        $code = str_pad((string) random_int(0, 10 ** self::DIGITS - 1), self::DIGITS, '0', STR_PAD_LEFT);

        // Only the newest code works.
        VolunteerLoginCode::where('email', $email)->whereNull('used_at')->update(['used_at' => now()]);
        VolunteerLoginCode::create([
            'email' => $email,
            'code_hash' => $this->hash($email, $code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'requested_ip' => $ip,
        ]);

        try {
            $this->mail->apply();
            Mail::to($email)->send(new VolunteerSignInCode($code, self::TTL_MINUTES));
        } catch (Throwable $e) {
            Log::error('Could not send a volunteer sign-in code', ['error' => $e->getMessage()]);
        }

        return true;
    }

    /** Check a code. True means the volunteer may be signed in. */
    public function verify(string $email, string $code, ?string $ip): bool
    {
        $email = strtolower(trim($email));
        $code = preg_replace('/\D/', '', $code);

        $ipKey = 'code-verify:ip:'.$ip;
        if (RateLimiter::tooManyAttempts($ipKey, 30) || $this->lockedOut($email)) {
            return false;
        }
        RateLimiter::hit($ipKey, 3600);

        $record = VolunteerLoginCode::usable()->where('email', $email)->latest('id')->first();
        if (! $record || $record->attempts >= self::MAX_ATTEMPTS) {
            RateLimiter::hit($this->failureKey($email), 86400);

            return false;
        }

        $record->increment('attempts');

        if (strlen($code) !== self::DIGITS || ! hash_equals($record->code_hash, $this->hash($email, $code))) {
            RateLimiter::hit($this->failureKey($email), 86400);

            return false;
        }

        $record->update(['used_at' => now()]);
        RateLimiter::clear($this->failureKey($email));

        return Volunteer::idsForEmail($email)->isNotEmpty();
    }

    /** Too many wrong codes for this email today: pause code sign-in for it. */
    public function lockedOut(string $email): bool
    {
        return RateLimiter::tooManyAttempts($this->failureKey(strtolower(trim($email))), self::MAX_FAILURES_PER_DAY);
    }

    private function failureKey(string $email): string
    {
        return 'code-verify:email:'.sha1($email);
    }

    private function hash(string $email, string $code): string
    {
        return hash_hmac('sha256', $email.'|'.$code, (string) config('app.key'));
    }
}
