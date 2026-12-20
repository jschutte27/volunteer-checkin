<?php

namespace App\Http\Controllers\Volunteer;

use App\Http\Controllers\Controller;
use App\Services\EmailCodeSignIn;
use App\Support\VolunteerSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** /me sign-in with a one-time code emailed to the volunteer. */
class EmailCodeController extends Controller
{
    private const SESSION_EMAIL = 'volunteer_code_email';

    public function __construct(private EmailCodeSignIn $codes) {}

    public function send(Request $request): RedirectResponse
    {
        abort_unless($this->codes->available(), 404);

        $email = $request->validate(['email' => ['required', 'email', 'max:255']])['email'];

        if (! $this->codes->send($email, $request->ip())) {
            return back()->withInput()->withErrors(['email' => 'Too many codes requested or wrong codes entered. Please try again later, or sign in with Google.']);
        }

        $request->session()->put(self::SESSION_EMAIL, strtolower(trim($email)));

        return redirect()->route('volunteer.code');
    }

    public function show(Request $request): View|RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_EMAIL);
        if (! $this->codes->available() || ! $email) {
            return redirect()->route('volunteer.sign-in');
        }

        return view('volunteer.enter-code', ['email' => $email, 'digits' => EmailCodeSignIn::DIGITS, 'minutes' => EmailCodeSignIn::TTL_MINUTES]);
    }

    public function verify(Request $request, VolunteerSession $session): RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_EMAIL);
        if (! $this->codes->available() || ! $email) {
            return redirect()->route('volunteer.sign-in');
        }

        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];

        if (! $this->codes->verify($email, $code, $request->ip())) {
            return back()->withErrors(['code' => 'That code is not right or has expired. Check the newest email, or ask for a new code.']);
        }

        $request->session()->forget(self::SESSION_EMAIL);
        $session->login($email);

        return redirect()->route('volunteer');
    }
}
