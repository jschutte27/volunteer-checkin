<?php

namespace App\Livewire;

use App\Http\Middleware\EnsureKiosk;
use App\Livewire\Concerns\CheckInFlow;
use App\Models\Announcement;
use App\Models\Kiosk;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Support\CheckInSettings;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The shared kiosk: find the volunteer by badge or name, then the check-in flow.
 */
#[Layout('layouts::kiosk')]
#[Title('Volunteer Check-In')]
class KioskScreen extends Component
{
    use CheckInFlow;

    public string $search = '';

    private ?Kiosk $kiosk = null;

    public function boot(): void
    {
        // Re-check the device on every request, including Livewire updates.
        $this->kiosk = request()->attributes->get(EnsureKiosk::ATTRIBUTE)
            ?? Kiosk::findByToken(request()->cookie(config('checkin.kiosk.cookie')));

        abort_unless($this->kiosk, 401, 'This device is not a paired kiosk.');
    }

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
        if ($volunteer) {
            $this->search = '';
            $this->beginFor($volunteer);
        }
    }

    public function startOver(): void
    {
        $this->reset('search', 'ministrySearch', 'volunteerId', 'ministryId', 'answers', 'outcome');
        $this->step = 'start';
    }

    /** Kept for the kiosk's idle timer and buttons. */
    public function resetKiosk(): void
    {
        $this->startOver();
    }

    protected function checkInKiosk(): ?Kiosk
    {
        return $this->kiosk;
    }

    protected function checkInMethod(): string
    {
        return Visit::CHECKIN_KIOSK;
    }

    protected function checkOutMethod(): string
    {
        return Visit::CHECKOUT_KIOSK;
    }

    public function render()
    {
        return view('livewire.kiosk-screen', [
            'announcement' => $this->step === 'start' ? Announcement::current() : null,
            'kioskName' => $this->kiosk?->name,
            'idleSeconds' => app(CheckInSettings::class)->kioskIdleResetSeconds(),
        ]);
    }
}
