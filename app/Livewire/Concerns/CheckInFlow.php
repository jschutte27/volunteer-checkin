<?php

namespace App\Livewire\Concerns;

use App\Models\Kiosk;
use App\Models\Ministry;
use App\Models\ScreeningQuestion;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Services\CheckInService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The check-in steps shared by the kiosk and the volunteer's own phone:
 * (check out) or (ministry -> screening questions -> done).
 *
 * The using component decides how the volunteer is identified, where
 * "start over" goes, and how the visit is recorded.
 */
trait CheckInFlow
{
    #[Locked]
    public string $step = 'start';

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

    /** Return to this component's first screen. */
    abstract public function startOver(): void;

    abstract protected function checkInKiosk(): ?Kiosk;

    abstract protected function checkInMethod(): string;

    abstract protected function checkOutMethod(): string;

    /** Begin the flow for a volunteer the component has already authorised. */
    protected function beginFor(Volunteer $volunteer): void
    {
        $this->volunteerId = $volunteer->id;
        $this->ministrySearch = '';
        $this->answers = [];
        $this->ministryId = null;
        $this->outcome = null;
        unset($this->volunteer);

        $this->step = match (true) {
            (bool) $volunteer->openVisit => 'checkout',
            app(CheckInService::class)->awaitingApproval($volunteer) => 'pending',
            default => 'ministry',
        };
    }

    #[Computed]
    public function volunteer(): ?Volunteer
    {
        return $this->volunteerId ? Volunteer::active()->with('openVisit.ministry')->find($this->volunteerId) : null;
    }

    // ---- Check out --------------------------------------------------

    public function checkOut(CheckInService $service): void
    {
        $volunteer = $this->volunteer;
        if (! $volunteer) {
            return;
        }

        $ministry = $volunteer->openVisit?->ministry?->name;
        if ($volunteer->openVisit) {
            // checkInKiosk(): the kiosk in use (null on /me), recorded as the check-out kiosk.
            $service->checkOut($volunteer->openVisit, $this->checkOutMethod(), $this->checkInKiosk());
        }

        $messages = app(\App\Support\CheckInSettings::class);
        $values = ['first_name' => $volunteer->first_name, 'last_name' => $volunteer->last_name, 'ministry' => $ministry];
        $this->finish('success', $messages->message('checkout_title', $values), $messages->message('checkout_message', $values));
    }

    // ---- Ministry ---------------------------------------------------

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

        $this->step = 'questions';
    }

    // ---- Screening questions ---------------------------------------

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

        $result = $service->checkIn($volunteer, $ministry, $this->answers, $this->checkInKiosk(), $this->checkInMethod());

        if ($result->passed()) {
            $note = $volunteer->isPendingApproval() && app(\App\Support\CheckInSettings::class)->enabled('signup_requires_approval')
                ? ' A staff member will confirm your registration before your next visit.'
                : '';
            $messages = app(\App\Support\CheckInSettings::class);
            $values = ['first_name' => $volunteer->first_name, 'last_name' => $volunteer->last_name, 'ministry' => $ministry->name];
            $this->finish('success', $messages->message('checkin_title', $values), $messages->message('checkin_message', $values).$note);
        } else {
            $this->finish('warning', 'Not checked in', $result->failureMessage());
        }
    }

    // ---- Navigation -----------------------------------------------

    public function back(): void
    {
        if ($this->step === 'questions') {
            $this->step = 'ministry';

            return;
        }

        $this->startOver();
    }

    protected function finish(string $tone, string $title, string $message): void
    {
        $this->outcome = compact('tone', 'title', 'message');
        $this->step = 'done';
        $text = app(\App\Support\CheckInSettings::class)->spokenText($title, $message);
        $this->dispatch('kiosk-feedback', tone: $tone, text: $text);
    }
}
