<?php

namespace App\Livewire;

use App\Livewire\Concerns\CheckInFlow;
use App\Models\Kiosk;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Services\SelfEditService;
use App\Support\VolunteerSession;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * A volunteer checking in/out on their own phone after signing in with Google.
 */
#[Layout('layouts::kiosk')]
#[Title('Check in')]
class VolunteerScreen extends Component
{
    use CheckInFlow;

    /** @var list<int> volunteers this Google account may act for */
    private array $allowedIds = [];

    /** Check-in being changed on the edit step (null: adding a new one). */
    #[Locked]
    public ?int $editVisitId = null;

    public ?int $editMinistryId = null;

    public ?string $editDate = null;

    public ?string $editStart = null;

    public ?string $editEnd = null;

    /** 'times' (arrived / left) or 'hours' (just a number of hours). */
    public string $editMode = 'times';

    public ?string $editHours = null;

    public ?string $notice = null;

    public function boot(): void
    {
        // Re-check on every request: email changed or volunteer deactivated -> out.
        $this->allowedIds = app(VolunteerSession::class)->volunteerIds();
        abort_if($this->allowedIds === [], 401, 'Please sign in again.');

        if ($this->volunteerId !== null && ! in_array($this->volunteerId, $this->allowedIds, true)) {
            $this->volunteerId = null;
            $this->step = 'start';
        }
    }

    public function mount(): void
    {
        $this->startOver();
    }

    /** Several volunteers share this email (e.g. a family): pick who is checking in. */
    #[Computed]
    public function people(): Collection
    {
        return Volunteer::whereIn('id', $this->allowedIds)->orderBy('first_name')->get(['id', 'first_name', 'last_name']);
    }

    public function selectVolunteer(int $id): void
    {
        if (in_array($id, $this->allowedIds, true) && ($volunteer = Volunteer::active()->find($id))) {
            $this->home($volunteer);
        }
    }

    public function startOver(): void
    {
        $this->reset('ministrySearch', 'ministryId', 'answers', 'outcome');

        if ($this->volunteerId !== null && ($volunteer = Volunteer::active()->find($this->volunteerId))) {
            $this->home($volunteer);

            return;
        }

        if (count($this->allowedIds) === 1) {
            $this->home(Volunteer::active()->findOrFail($this->allowedIds[0]));

            return;
        }

        $this->volunteerId = null;
        $this->step = 'start';
    }

    /** Families sharing an email: go back to "Who is checking in?". */
    public function switchPerson(): void
    {
        $this->volunteerId = null;
        $this->notice = null;
        $this->step = 'start';
    }

    /** Their home screen: status, a check-in or check-out button, and recent check-ins. */
    private function home(Volunteer $volunteer): void
    {
        $this->beginFor($volunteer);
        if ($this->step !== 'pending') {
            $this->step = 'home';
        }
        unset($this->recentVisits);
    }

    /** "Check in" on the home screen: on to choosing a ministry. */
    public function startCheckIn(): void
    {
        if ($this->step === 'home' && $this->volunteer && ! $this->volunteer->openVisit) {
            $this->notice = null;
            $this->beginFor($this->volunteer);
        }
    }

    /** @return Collection<int, Visit> */
    #[Computed]
    public function recentVisits(): Collection
    {
        return $this->volunteerId
            ? Visit::with('ministry:id,name')->where('volunteer_id', $this->volunteerId)
                ->latest('checked_in_at')->limit(10)->get()
            : collect();
    }

    /** @return list<int> ids of the recent check-ins this volunteer may change */
    #[Computed]
    public function editableIds(): array
    {
        $service = app(SelfEditService::class);

        return $this->volunteer && $service->enabled()
            ? $service->editable($this->volunteer)->pluck('id')->all()
            : [];
    }

    #[Computed]
    public function selfEditEnabled(): bool
    {
        return app(SelfEditService::class)->enabled();
    }

    // ---- Fixing recent check-ins (when the setting allows it) -------

    public function editVisit(int $id): void
    {
        $visit = Visit::find($id);
        if (! $visit || ! $this->volunteer || ! app(SelfEditService::class)->canEdit($this->volunteer, $visit)) {
            return;
        }

        $tz = config('app.timezone');
        $this->editVisitId = $visit->id;
        $this->editMinistryId = $visit->ministry_id;
        $this->editDate = $visit->checked_in_at->timezone($tz)->format('Y-m-d');
        $this->editStart = $visit->checked_in_at->timezone($tz)->format('H:i');
        $this->editEnd = $visit->checked_out_at?->timezone($tz)->format('H:i');
        $this->editMode = $visit->hours_only ? 'hours' : 'times';
        $this->editHours = $visit->hours_only ? rtrim(rtrim(number_format($visit->duration_minutes / 60, 2, '.', ''), '0'), '.') : null;
        if ($visit->hours_only) {
            $this->editStart = $this->editEnd = null;
        }
        $this->resetErrorBag();
        $this->notice = null;
        $this->step = 'edit';
    }

    public function addVisit(): void
    {
        if (! $this->volunteer || ! app(SelfEditService::class)->enabled()) {
            return;
        }

        $this->editVisitId = null;
        $this->editMinistryId = $this->volunteer->default_ministry_id ?? $this->volunteer->last_ministry_id;
        $this->editDate = now()->format('Y-m-d');
        $this->editStart = null;
        $this->editEnd = null;
        $this->editMode = 'times';
        $this->editHours = null;
        $this->resetErrorBag();
        $this->notice = null;
        $this->step = 'edit';
    }

    public function saveVisit(SelfEditService $service): void
    {
        if ($this->step !== 'edit' || ! $this->volunteer) {
            return;
        }

        $visit = $this->editVisitId ? Visit::find($this->editVisitId) : null;
        $hoursOnly = $this->editMode === 'hours';
        $service->save($this->volunteer, $visit, $this->editMinistryId, $this->editDate,
            $hoursOnly ? null : $this->editStart, $hoursOnly ? null : $this->editEnd,
            $hoursOnly ? (string) $this->editHours : null);

        $this->notice = $visit ? 'Check-in updated.' : 'Check-in added.';
        $this->home($this->volunteer);
    }

    public function cancelEdit(): void
    {
        $this->resetErrorBag();
        $this->startOver();
    }

    /** @return Collection<int, string> active ministries for the edit form */
    #[Computed]
    public function ministryOptions(): Collection
    {
        return \App\Models\Ministry::active()->ordered()->pluck('name', 'id');
    }

    #[Computed]
    /** @return array<string, string>|null label => hours, e.g. ['This month' => '12.5', ...] */
    public function hoursSummary(): ?array
    {
        if (! $this->volunteerId) {
            return null;
        }

        $hours = fn ($from, $to) => number_format(Visit::countable()
            ->where('volunteer_id', $this->volunteerId)
            ->whereBetween('checked_in_at', [$from, $to])
            ->sum('duration_minutes') / 60, 1);
        $now = now();
        $lastMonth = $now->copy()->subMonthNoOverflow();

        return [
            'This month' => $hours($now->copy()->startOfMonth(), $now->copy()->endOfMonth()),
            'Last month' => $hours($lastMonth->copy()->startOfMonth(), $lastMonth->copy()->endOfMonth()),
            'This year' => $hours($now->copy()->startOfYear(), $now->copy()->endOfYear()),
        ];
    }

    protected function checkInKiosk(): ?Kiosk
    {
        return null;
    }

    protected function checkInMethod(): string
    {
        return Visit::CHECKIN_SELF;
    }

    protected function checkOutMethod(): string
    {
        return Visit::CHECKOUT_SELF;
    }

    public function render()
    {
        return view('livewire.volunteer-screen', [
            'signedInAs' => app(VolunteerSession::class)->email(),
        ]);
    }
}
