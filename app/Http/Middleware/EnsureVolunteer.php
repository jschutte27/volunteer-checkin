<?php

namespace App\Http\Middleware;

use App\Support\CheckInSettings;
use App\Support\VolunteerSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Volunteer self check-in pages: needs the feature on and a signed-in volunteer. */
class EnsureVolunteer
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app(CheckInSettings::class)->enabled('self_check_in_enabled')) {
            return response()->view('volunteer.disabled', status: 403);
        }

        if (! app(VolunteerSession::class)->check()) {
            return $request->hasHeader('X-Livewire')
                ? abort(401)
                : redirect()->route('volunteer.sign-in');
        }

        return $next($request);
    }
}
