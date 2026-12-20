<?php

namespace App\Support;

use App\Models\Volunteer;
use App\Models\VolunteerDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Who is signed in on a volunteer's own phone. Separate from admin logins:
 * a volunteer session never grants access to the admin panel.
 *
 * One email can belong to several volunteers (a family sharing an address),
 * so access is by email and covers every active volunteer with it.
 *
 * Each sign-in is a VolunteerDevice row; the phone keeps a random token in a
 * cookie for REMEMBER_DAYS. Both the session and the cookie are checked
 * against that row on every request, so signing out, or an admin using
 * "Sign out phones", ends access immediately everywhere.
 */
class VolunteerSession
{
    private const SESSION_KEY = 'volunteer_auth';

    private const COOKIE = 'volunteer_remember';

    public const REMEMBER_DAYS = 60;

    private function request(): Request
    {
        return request();
    }

    public function login(string $email): void
    {
        $email = strtolower(trim($email));
        $token = Str::random(64);
        $userAgent = $this->request()->userAgent();

        $device = VolunteerDevice::create([
            'email' => $email,
            'token_hash' => VolunteerDevice::hashToken($token),
            'ip' => $this->request()->ip(),
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::REMEMBER_DAYS),
        ]);

        session()->regenerate();
        session()->put(self::SESSION_KEY, ['email' => $email, 'device' => $device->id]);

        Cookie::queue(Cookie::make(
            name: self::COOKIE,
            value: $token,
            minutes: self::REMEMBER_DAYS * 24 * 60,
            httpOnly: true,
            secure: $this->request()->isSecure() || config('session.secure'),
            sameSite: 'lax',
        ));
    }

    public function logout(): void
    {
        if ($id = session()->get(self::SESSION_KEY.'.device')) {
            VolunteerDevice::whereKey($id)->delete();
        }

        session()->forget(self::SESSION_KEY);
        session()->regenerate();
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    /** Sign out every phone using this email. Returns how many were signed out. */
    public static function revokeAll(string $email): int
    {
        return VolunteerDevice::where('email', strtolower(trim($email)))->delete();
    }

    public static function deviceCount(?string $email): int
    {
        return blank($email) ? 0 : VolunteerDevice::usable()->where('email', strtolower(trim($email)))->count();
    }

    public function email(): ?string
    {
        $auth = session()->get(self::SESSION_KEY);

        if (is_array($auth) && isset($auth['device'], $auth['email'])) {
            $device = VolunteerDevice::usable()->find($auth['device']);
            if ($device && $device->email === $auth['email']) {
                $this->touch($device);

                return $device->email;
            }

            session()->forget(self::SESSION_KEY);
        }

        $token = $this->request()->cookie(self::COOKIE);
        if (is_string($token) && $token !== '') {
            $device = VolunteerDevice::usable()->where('token_hash', VolunteerDevice::hashToken($token))->first();
            if ($device) {
                session()->put(self::SESSION_KEY, ['email' => $device->email, 'device' => $device->id]);
                $this->touch($device);

                return $device->email;
            }

            Cookie::queue(Cookie::forget(self::COOKIE));
        }

        return null;
    }

    private function touch(VolunteerDevice $device): void
    {
        if ($device->last_used_at === null || $device->last_used_at->lt(now()->subMinutes(5))) {
            $device->forceFill(['last_used_at' => now(), 'ip' => $this->request()->ip()])->save();
        }
    }

    /**
     * Active volunteers this person may check in, looked up fresh each time so
     * a deactivated volunteer or a changed email takes effect immediately.
     *
     * @return list<int>
     */
    public function volunteerIds(): array
    {
        $email = $this->email();

        return $email ? Volunteer::idsForEmail($email)->all() : [];
    }

    public function check(): bool
    {
        return $this->volunteerIds() !== [];
    }
}
