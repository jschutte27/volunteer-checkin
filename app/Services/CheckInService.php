<?php

namespace App\Services;

use App\Models\AutoCheckoutRun;
use App\Models\Kiosk;
use App\Models\Ministry;
use App\Models\ScreeningQuestion;
use App\Models\User;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Notifications\VolunteerSignedUp;
use App\Support\CheckInResult;
use App\Support\CheckInSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Throwable;

class CheckInService
{
    public function __construct(private CheckInSettings $settings) {}

    /**
     * Check a volunteer in. Answers are keyed by screening question ID.
     *
     * Same as the legacy app: if any answer differs from the expected answer,
     * the visit is still recorded (for the audit trail) but closed straight away,
     * and the volunteer is told they are not checked in.
     *
     * @param  array<int, bool>  $answers
     */
    public function checkIn(Volunteer $volunteer, Ministry $ministry, array $answers = [], ?Kiosk $kiosk = null, string $method = Visit::CHECKIN_KIOSK): CheckInResult
    {
        if (! $volunteer->active) {
            throw new InvalidArgumentException('Volunteer is not active.');
        }

        if ($this->awaitingApproval($volunteer)) {
            throw new InvalidArgumentException('Volunteer is waiting for approval.');
        }

        if (! $ministry->active) {
            throw new InvalidArgumentException('Ministry is not active.');
        }

        $questions = ScreeningQuestion::active()->ordered()->get();
        $missing = $questions->reject(fn (ScreeningQuestion $q) => array_key_exists($q->id, $answers));
        if ($missing->isNotEmpty()) {
            throw new InvalidArgumentException('Every screening question must be answered.');
        }

        return DB::transaction(function () use ($volunteer, $ministry, $answers, $kiosk, $questions, $method) {
            // One open visit per volunteer: close any stale one before opening a new one.
            Visit::where('volunteer_id', $volunteer->id)->open()->lockForUpdate()->get()
                ->each(fn (Visit $v) => $this->close($v, $method === Visit::CHECKIN_SELF ? Visit::CHECKOUT_SELF : Visit::CHECKOUT_KIOSK));

            $failed = $questions->filter(fn (ScreeningQuestion $q) => (bool) $answers[$q->id] !== $q->expected_answer);
            $now = now();

            $visit = Visit::create([
                'volunteer_id' => $volunteer->id,
                'ministry_id' => $ministry->id,
                'kiosk_id' => $kiosk?->id,
                'check_in_method' => $method,
                'checked_in_at' => $now,
                'passed_screening' => $failed->isEmpty(),
                'checked_out_at' => $failed->isEmpty() ? null : $now,
                'checkout_method' => $failed->isEmpty() ? null : Visit::CHECKOUT_SCREENING,
            ]);

            foreach ($questions as $q) {
                $visit->answers()->create([
                    'screening_question_id' => $q->id,
                    'question' => $q->question,
                    'answer' => (bool) $answers[$q->id],
                    'expected_answer' => $q->expected_answer,
                ]);
            }

            $volunteer->forceFill([
                'last_ministry_id' => $ministry->id,
                'last_checked_in_at' => $now,
            ])->save();

            return new CheckInResult($visit, $failed->values());
        });
    }

    /**
     * A self sign-up that isn't approved yet may check in once (their first
     * visit); after that they're blocked until an admin approves them.
     */
    public function awaitingApproval(Volunteer $volunteer): bool
    {
        return $volunteer->isPendingApproval()
            && $this->settings->enabled('signup_requires_approval')
            && $volunteer->visits()->exists();
    }

    /**
     * Register a new volunteer from the kiosk. If the email already belongs to
     * an active volunteer, that record is returned instead of a duplicate.
     *
     * @param  array{first_name: string, last_name: string, email?: ?string, cell_phone?: ?string}  $data
     */
    public function signUp(array $data): Volunteer
    {
        $email = filled($data['email'] ?? null) ? strtolower(trim($data['email'])) : null;

        if ($email && ($existing = Volunteer::active()->where('email', $email)->first())) {
            return $existing;
        }

        $volunteer = Volunteer::create([
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
            'email' => $email,
            'cell_phone' => filled($data['cell_phone'] ?? null) ? trim($data['cell_phone']) : null,
            'active' => true,
            'signed_up_at' => now(),
            'approved_at' => $this->settings->enabled('signup_requires_approval') ? null : now(),
        ]);

        $this->notifyAdminsOfSignup($volunteer);

        return $volunteer;
    }

    /** Email admins who asked to hear about sign-ups. Never blocks the kiosk. */
    private function notifyAdminsOfSignup(Volunteer $volunteer): void
    {
        $admins = User::admins()->where('notify_signups', true)->whereNotNull('email')->get();
        if ($admins->isEmpty()) {
            return;
        }

        try {
            Notification::send($admins, new VolunteerSignedUp($volunteer, $volunteer->approved_at === null));
        } catch (Throwable $e) {
            Log::warning('Could not email admins about a volunteer sign-up', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Existing volunteers who might be the person signing up, so the kiosk can
     * ask "Is this you?" before creating a duplicate: same email, similar name
     * (first initial + start of last name), or first/last name swapped.
     *
     * @return Collection<int, Volunteer>
     */
    public function possibleMatches(string $firstName, string $lastName, ?string $email = null, int $limit = 6): Collection
    {
        $first = trim($firstName);
        $last = trim($lastName);
        $like = fn (string $value) => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value).'%';

        if ($first === '' || $last === '') {
            return collect();
        }

        return Volunteer::active()
            ->where(function ($q) use ($first, $last, $email, $like) {
                $q->where(fn ($q) => $q
                    ->where('first_name', 'like', $like(mb_substr($first, 0, 1)))
                    ->where('last_name', 'like', $like(mb_substr($last, 0, 3))))
                  ->orWhere(fn ($q) => $q
                    ->where('first_name', 'like', $like(mb_substr($last, 0, 3)))
                    ->where('last_name', 'like', $like(mb_substr($first, 0, 3))));

                if (filled($email)) {
                    $q->orWhereRaw('lower(email) = ?', [strtolower(trim($email))]);
                }
            })
            ->orderBy('last_name')->orderBy('first_name')
            ->limit($limit)
            ->get(['id', 'first_name', 'last_name']);
    }

    public function checkOut(Visit $visit, string $method = Visit::CHECKOUT_KIOSK, ?Kiosk $kiosk = null): Visit
    {
        if (! $visit->isOpen()) {
            return $visit;
        }

        return $this->close($visit, $method, $kiosk);
    }

    /**
     * Close every visit open for longer than the configured limit (legacy /AUTOCHECK).
     *
     * The real leaving time is unknown, so the visit is closed at check-in time
     * plus a configured credit (seslogin does the same with one hour). Admins can
     * correct the time afterwards.
     */
    public function autoCheckOut(string $triggeredBy, ?int $olderThanMinutes = null): int
    {
        $minutes = $olderThanMinutes ?? $this->settings->autoCheckoutMinutes();
        $credit = $this->settings->autoCheckoutCreditMinutes();
        $count = 0;

        Visit::open()
            ->where('checked_in_at', '<', now()->subMinutes($minutes))
            ->chunkById(200, function ($visits) use ($credit, &$count) {
                foreach ($visits as $visit) {
                    $out = $visit->checked_in_at->copy()->addMinutes($credit);
                    $visit->forceFill([
                        'checked_out_at' => $out->isFuture() ? now() : $out,
                        'checkout_method' => Visit::CHECKOUT_AUTO,
                    ])->save();
                    $count++;
                }
            });

        AutoCheckoutRun::create(['triggered_by' => $triggeredBy, 'closed_count' => $count]);

        return $count;
    }

    /**
     * Ministries to offer first on the kiosk: the volunteer's last and default
     * picks, then the ones most used recently.
     *
     * @return Collection<int, Ministry>
     */
    public function suggestedMinistries(Volunteer $volunteer, int $limit = 6): Collection
    {
        $popularIds = Visit::query()
            ->where('checked_in_at', '>=', now()->subDays(30))
            ->whereNotNull('ministry_id')
            ->groupBy('ministry_id')
            ->orderByRaw('count(*) desc')
            ->limit($limit)
            ->pluck('ministry_id');

        // Default first: the kiosk preselects the first suggestion, so Enter picks it.
        $ids = collect([$volunteer->default_ministry_id, $volunteer->last_ministry_id])
            ->merge($popularIds)
            ->filter()
            ->unique()
            ->values();

        $ministries = Ministry::active()->whereIn('id', $ids)->get()->keyBy('id');

        return $ids->map(fn ($id) => $ministries->get($id))->filter()->take($limit)->values();
    }

    private function close(Visit $visit, string $method, ?Kiosk $kiosk = null): Visit
    {
        $visit->forceFill([
            'checked_out_at' => now(),
            'checkout_method' => $method,
            'checkout_kiosk_id' => $kiosk?->id,
        ])->save();

        return $visit;
    }
}
