<?php

namespace App\Livewire;

use App\Http\Middleware\EnsureKiosk;
use App\Livewire\Concerns\CheckInFlow;
use App\Models\Announcement;
use App\Models\Kiosk;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Services\CheckInService;
use App\Support\CheckInSettings;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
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

    // ---- New volunteer sign-up form ----
    public string $firstName = '';

    public string $lastName = '';

    public string $email = '';

    public string $phone = '';

    /** @var list<int> existing volunteers offered as "Is this you?" */
    #[Locked]
    public array $signupMatchIds = [];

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
    public function submitSearch(?string $term = null): void
    {
        // The browser passes what is in the box, so a scan isn't lost to the search debounce.
        $term = mb_substr(trim($term ?? $this->search), 0, 100);
        if ($term === '' || $this->step !== 'start') {
            return;
        }
        if ($term !== $this->search) {
            $this->search = $term;
            unset($this->matches);
        }

        $byBadge = Volunteer::active()->where('badge_code', $term)->first();
        if ($byBadge) {
            $this->startFor($byBadge->id);

            return;
        }

        if ($this->matches->count() === 1) {
            $this->startFor($this->matches->first()->id);
        }
    }

    /** Tapping a name: only people listed for the current search can be chosen. */
    public function selectVolunteer(int $id): void
    {
        if ($this->step === 'start' && $this->matches->contains('id', $id)) {
            $this->startFor($id);
        }
    }

    private function startFor(int $id): void
    {
        $volunteer = Volunteer::active()->find($id);
        if ($volunteer) {
            $this->search = '';
            unset($this->matches);
            $this->beginFor($volunteer);
        }
    }

    // ---- New volunteer sign-up ----------------------------------------

    public function signupEnabled(): bool
    {
        return app(CheckInSettings::class)->enabled('kiosk_signup_enabled');
    }

    public function startSignup(): void
    {
        if (! $this->signupEnabled()) {
            return;
        }

        $this->reset('firstName', 'lastName', 'email', 'phone');
        $this->resetValidation();
        $this->step = 'signup';
    }

    public function submitSignup(CheckInService $service): void
    {
        if (! $this->signupEnabled() || $this->step !== 'signup') {
            return;
        }

        $data = $this->validate([
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ], attributes: ['firstName' => 'first name', 'lastName' => 'last name']);

        if (filled($data['email'])
            && Volunteer::where('active', false)->whereRaw('lower(email) = ?', [strtolower(trim($data['email']))])->exists()) {
            $this->addError('email', 'This email is already registered. Please see a staff member.');

            return;
        }

        // Same email as an active volunteer: that's them (signUp reuses the record).
        $emailMatch = filled($data['email'])
            && Volunteer::active()->whereRaw('lower(email) = ?', [strtolower(trim($data['email']))])->exists();

        // Similar existing volunteers? Ask before creating a duplicate.
        $matches = $emailMatch ? collect() : $service->possibleMatches($data['firstName'], $data['lastName'], $data['email']);
        if ($matches->isNotEmpty()) {
            $this->signupMatchIds = $matches->pluck('id')->all();
            $this->step = 'signup-match';

            return;
        }

        $this->createSignup($service);
    }

    #[Computed]
    public function signupMatches(): Collection
    {
        return Volunteer::active()->whereIn('id', $this->signupMatchIds)
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name']);
    }

    /** "That's me": continue as the existing volunteer. */
    public function useExistingVolunteer(int $id): void
    {
        if ($this->step === 'signup-match' && in_array($id, $this->signupMatchIds, true)) {
            $this->startFor($id);
            $this->reset('firstName', 'lastName', 'email', 'phone', 'signupMatchIds');
        }
    }

    /** "None of these are me": create the new volunteer. */
    public function confirmNewVolunteer(CheckInService $service): void
    {
        if ($this->step === 'signup-match' && $this->signupEnabled()) {
            $this->createSignup($service);
        }
    }

    private function createSignup(CheckInService $service): void
    {
        $volunteer = $service->signUp([
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'email' => $this->email,
            'cell_phone' => $this->phone,
        ]);

        $this->reset('firstName', 'lastName', 'email', 'phone', 'signupMatchIds');
        $this->beginFor($volunteer);
    }

    public function startOver(): void
    {
        $this->reset('search', 'ministrySearch', 'volunteerId', 'ministryId', 'answers', 'outcome', 'firstName', 'lastName', 'email', 'phone', 'signupMatchIds');
        $this->resetValidation();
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
