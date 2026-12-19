<?php

namespace App\Livewire;

use App\Livewire\Concerns\CheckInFlow;
use App\Models\Kiosk;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Support\VolunteerSession;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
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
            $this->beginFor($volunteer);
        }
    }

    public function startOver(): void
    {
        $this->reset('ministrySearch', 'ministryId', 'answers', 'outcome');

        if (count($this->allowedIds) === 1) {
            $this->beginFor(Volunteer::active()->findOrFail($this->allowedIds[0]));

            return;
        }

        $this->volunteerId = null;
        $this->step = 'start';
    }

    #[Computed]
    public function hoursThisYear(): ?string
    {
        if (! $this->volunteerId) {
            return null;
        }

        $minutes = Visit::countable()
            ->where('volunteer_id', $this->volunteerId)
            ->where('checked_in_at', '>=', now()->startOfYear())
            ->sum('duration_minutes');

        return number_format($minutes / 60, 1);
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
