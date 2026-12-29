<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\CheckInSettings;
use App\Support\VolunteerSession;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController extends Controller
{
    private const INTENT = 'oauth_intent';

    /** Admin sign-in (Filament login page). */
    public function redirect(): RedirectResponse
    {
        session()->put(self::INTENT, 'admin');

        return $this->toGoogle();
    }

    /** Volunteer sign-in for self check-in on their own phone. */
    public function redirectVolunteer(): RedirectResponse
    {
        session()->put(self::INTENT, 'volunteer');

        return $this->toGoogle();
    }

    private function toGoogle(): RedirectResponse
    {
        return Socialite::driver('google')
            ->scopes(['openid', 'email', 'profile'])
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    public function callback(): RedirectResponse
    {
        $intent = session()->pull(self::INTENT, 'admin');
        $fail = fn (string $message) => $intent === 'volunteer' ? $this->failVolunteer($message) : $this->fail($message);

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            Log::warning('Google OAuth callback failed', ['error' => $e->getMessage()]);

            return $fail('Google sign-in failed. Please try again.');
        }

        $email = strtolower((string) $google->getEmail());
        $verified = (bool) ($google->user['email_verified'] ?? $google->user['verified_email'] ?? false);

        if ($intent === 'volunteer') {
            return $this->volunteerCallback($email, $verified);
        }

        if (! $verified || ! User::isAllowedAdminEmail($email)) {
            Log::notice('Rejected admin sign-in', ['email' => $email, 'verified' => $verified]);

            return $this->fail("The account {$email} is not allowed to use the admin panel.");
        }

        // Prefer the row an admin pre-created for this email.
        $user = User::where('email', $email)->first()
            ?? User::where('google_id', $google->getId())->first()
            ?? new User;

        $user->fill([
            'name' => $google->getName() ?: $email,
            'email' => $email,
            'google_id' => $google->getId(),
            // A profile picture is cosmetic: never let an odd URL block sign-in.
            'avatar_url' => strlen((string) $google->getAvatar()) <= 4000 ? $google->getAvatar() : null,
            'last_login_at' => now(),
            'is_admin' => true,
        ]);
        $user->email_verified_at ??= now();
        $user->save();

        Auth::login($user, remember: true);
        request()->session()->regenerate();

        return redirect()->intended(Filament::getPanel('admin')->getUrl());
    }

    private function volunteerCallback(string $email, bool $verified): RedirectResponse
    {
        if (! app(CheckInSettings::class)->enabled('self_check_in_enabled')) {
            return redirect()->route('volunteer');
        }

        if (! $verified || Volunteer::idsForEmail($email)->isEmpty()) {
            Log::notice('Rejected volunteer sign-in', ['email' => $email, 'verified' => $verified]);

            return $this->failVolunteer("No active volunteer record uses {$email}. Ask a staff member to add this email to your volunteer record.");
        }

        app(VolunteerSession::class)->login($email);

        return redirect()->route('volunteer');
    }

    private function failVolunteer(string $message): RedirectResponse
    {
        return redirect()->route('volunteer.sign-in')->with('volunteer_error', $message);
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('filament.admin.auth.login')->with('oauth_error', $message);
    }
}
