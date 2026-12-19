<?php

namespace App\Livewire;

use App\Http\Middleware\EnsureKiosk;
use App\Models\Announcement;
use App\Models\Kiosk;
use App\Models\Ministry;
use App\Models\ScreeningQuestion;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Services\CheckInService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The kiosk wizard: find volunteer -> (check out) or (ministry -> questions -> done).
 */
#[Layout('layouts::kiosk')]
#[Title('Volunteer Check-In')]
class KioskScreen extends Component
{
    public const STEP_START = 'start';
    public const STEP_CHECKOUT = 'checkout';
    public const STEP_MINISTRY = 'ministry';
    public const STEP_QUESTIONS = 'questions';
    public const STEP_DONE = 'done';

    #[Locked]
    public string $step = self::STEP_START;

    public string $search = '';

    public string $ministrySearch = '';

    #[Locked]
    public ?int $volunteerId = null;

    #[Locked]
    public ?int $ministryId = null;

    /** @var array<int, bool> question id => answer */
    #[Locked]
    public array $answers = [];

    /** @var array{tone: string, title: string, message: string}|null */
    #[Locked]
    public ?array $outcome = null;

    private ?Kiosk $kiosk = null;

    public function boot(): void
    {
        // Re-check the device on every request, including Livewire updates.
        $this->kiosk = request()->attributes->get(EnsureKiosk::ATTRIBUTE)
            ?? Kiosk::findByToken(request()->cookie(config('checkin.kiosk.cookie')));

        abort_unless($this->kiosk, 401, 'This device is not a paired kiosk.');
    }

    // ---- Step 1: find the volunteer ----------------------------------

    #[Computed]
    public function matches(): Collection
    {
        $term = trim($this->search);

        if (mb_strlen($term) < 2) {
            return collect();
        }

        return Volunteer::active()
            ->search($term)
            ->orderBy('last_name')->orderBy('first_name')
            ->limit(8)
            ->get(['id', 'first_name', 'last_name']);
    }

    /** Enter key: a badge scan or a single name match selects straight away. */
    public function submitSearch(): void
    {
        $term = trim($this->search);
        if ($term === '') {
            return;
        }

        $byBadge = Volunteer::active()->where('badge_code', $term)->first();
        if ($byBadge) {
            $this->selectVolunteer($byBadge->id);

            return;
        }

        if ($this->matches->count() === 1) {
            $this->selectVolunteer($this->matches->first()->id);
        }
    }

    public function selectVolunteer(int $id): void
    {
        $volunteer = Volunteer::active()->find($id);
        if (! $volunteer) {
            return;
        }

        $this->volunteerId = $volunteer->id;
        $this->search = '';
        $this->ministrySearch = '';
        $this->answers = [];
        $this->ministryId = null;

        $this->step = $volunteer->openVisit ? self::STEP_CHECKOUT : self::STEP_MINISTRY;
    }

    #[Computed]
    public function volunteer(): ?Volunteer
    {
        return $this->volunteerId ? Volunteer::with('openVisit.ministry')->find($this->volunteerId) : null;
    }

    // ---- Check out --------------------------------------------------

    public function checkOut(CheckInService $service): void
    {
        $visit = $this->volunteer?->openVisit;
        if ($visit) {
            $service->checkOut($visit, Visit::CHECKOUT_KIOSK);
        }

        $this->finish('success', 'Checked out', "Thanks for serving today, {$this->volunteer->first_name}!");
    }

    // ---- Step 2: ministry ------------------------------------------------

    #[Computed]
    public function suggestedMinistries(): Collection
    {
        return $this->volunteer
            ? app(CheckInService::class)->suggestedMinistries($this->volunteer)
            : collect();
    }

    #[Computed]
    public function otherMinistries(): Collection
    {
        $query = Ministry::active()->ordered();

        $term = trim($this->ministrySearch);
        if ($term !== '') {
            $query->where('name', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%');
        } else {
            $query->whereNotIn('id', $this->suggestedMinistries->pluck('id'));
        }

        return $query->get(['id', 'name', 'category'])->groupBy(fn ($m) => $m->category ?: 'Other');
    }

    public function chooseMinistry(int $id, CheckInService $service): void
    {
        if (! $this->volunteer || ! Ministry::active()->whereKey($id)->exists()) {
            return;
        }

        $this->ministryId = $id;

        if ($this->questions->isEmpty()) {
            $this->complete($service);

            return;
        }

        $this->step = self::STEP_QUESTIONS;
    }

    // ---- Step 3: screening questions -------------------------------

    #[Computed]
    public function questions(): Collection
    {
        return ScreeningQuestion::active()->ordered()->get(['id', 'question']);
    }

    public function answer(int $questionId, bool $value): void
    {
        if ($this->questions->contains('id', $questionId)) {
            $this->answers[$questionId] = $value;
        }
    }

    public function allAnswered(): bool
    {
        return $this->questions->every(fn ($q) => array_key_exists($q->id, $this->answers));
    }

    public function complete(CheckInService $service): void
    {
        $volunteer = $this->volunteer;
        $ministry = $this->ministryId ? Ministry::find($this->ministryId) : null;

        if (! $volunteer || ! $ministry || ! $this->allAnswered()) {
            return;
        }

        $result = $service->checkIn($volunteer, $ministry, $this->answers, $this->kiosk);

        if ($result->passed()) {
            $this->finish('success', "Welcome, {$volunteer->first_name}!", "You're checked in to {$ministry->name}. Thank you for being here!");
        } else {
            $this->finish('warning', 'Not checked in', $result->failureMessage());
        }
    }

    // ---- Navigation -----------------------------------------------

    public function back(): void
    {
        $this->step = match ($this->step) {
            self::STEP_QUESTIONS => self::STEP_MINISTRY,
            default => self::STEP_START,
        };

        if ($this->step === self::STEP_START) {
            $this->resetKiosk();
        }
    }

    public function resetKiosk(): void
    {
        $this->reset('search', 'ministrySearch', 'volunteerId', 'ministryId', 'answers', 'outcome');
        $this->step = self::STEP_START;
    }

    private function finish(string $tone, string $title, string $message): void
    {
        $this->outcome = compact('tone', 'title', 'message');
        $this->step = self::STEP_DONE;
        $this->dispatch('kiosk-feedback', tone: $tone, text: "{$title}. {$message}");
    }

    public function render()
    {
        return view('livewire.kiosk-screen', [
            'announcement' => $this->step === self::STEP_START ? Announcement::current() : null,
            'kioskName' => $this->kiosk?->name,
            'idleSeconds' => app(\App\Support\CheckInSettings::class)->kioskIdleResetSeconds(),
        ]);
    }
}
