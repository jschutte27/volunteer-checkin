<?php

namespace App\Support;

use App\Models\Volunteer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Who is signed in on a volunteer's own phone. Separate from admin logins:
 * a volunteer session never grants access to the admin panel.
 *
 * One Google email can belong to several volunteers (a family sharing an
 * address), so the session holds a list of volunteer ids. It is remembered
 * in an encrypted cookie so volunteers don't sign in on every visit, and it
 * is re-checked against the database on every request.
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

        session()->regenerate();
        session()->put(self::SESSION_KEY, ['email' => $email]);

        Cookie::queue(Cookie::make(
            name: self::COOKIE,
            value: json_encode(['email' => $email, 'until' => now()->addDays(self::REMEMBER_DAYS)->timestamp]),
            minutes: self::REMEMBER_DAYS * 24 * 60,
            httpOnly: true,
            secure: $this->request()->isSecure() || config('session.secure'),
            sameSite: 'lax',
        ));
    }

    public function logout(): void
    {
        session()->forget(self::SESSION_KEY);
        session()->regenerate();
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    public function email(): ?string
    {
        $email = session()->get(self::SESSION_KEY.'.email');

        if (! $email) {
            $remembered = json_decode((string) $this->request()->cookie(self::COOKIE), true);
            if (is_array($remembered) && ($remembered['until'] ?? 0) > time() && filled($remembered['email'] ?? null)) {
                $email = $remembered['email'];
                session()->put(self::SESSION_KEY, ['email' => $email]);
            }
        }

        return $email ?: null;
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
