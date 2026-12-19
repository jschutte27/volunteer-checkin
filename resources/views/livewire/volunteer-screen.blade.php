<div class="kiosk self-service">
    <header class="kiosk-header">
        @include('partials.brand')
        <form method="POST" action="{{ route('volunteer.sign-out') }}">
            @csrf
            <button type="submit" class="btn btn-ghost">Sign out</button>
        </form>
    </header>

    <main class="kiosk-main">
        @switch($step)
            {{-- ===== Several volunteers share this Google account ===== --}}
            @case('start')
                <h1>Who is checking in?</h1>
                <ul class="choice-list">
                    @foreach ($this->people as $person)
                        <li wire:key="p-{{ $person->id }}">
                            <button type="button" class="btn btn-choice" wire:click="selectVolunteer({{ $person->id }})">
                                {{ $person->first_name }} {{ $person->last_name }}
                            </button>
                        </li>
                    @endforeach
                </ul>
                @break

            @default
                @include('livewire.partials.check-in-steps', ['selfService' => true])
        @endswitch

        @if ($this->hoursThisYear !== null && $step !== 'done')
            <p class="hint self-service-stats">Your hours this year: <strong>{{ $this->hoursThisYear }}</strong></p>
        @endif
    </main>

    <footer class="kiosk-footer">Signed in as {{ $signedInAs }}</footer>
</div>
