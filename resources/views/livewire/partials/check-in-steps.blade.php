{{-- Check-in steps shared by the kiosk and the volunteer's phone ($selfService). --}}
@switch($step)
            {{-- ===== Already here: check out ===== --}}
            @case('checkout')
                @php($visit = $this->volunteer?->openVisit)
                <h1>Hi {{ $this->volunteer?->first_name }}!</h1>
                @if ($visit)
                    <p class="lead">
                        You checked in at <strong>{{ $visit->checked_in_at->timezone(config('app.timezone'))->format('g:i A') }}</strong>
                        @if ($visit->checked_in_at->isToday()) today @else on {{ $visit->checked_in_at->format('M j') }} @endif
                        @if ($visit->ministry) for <strong>{{ $visit->ministry->name }}</strong>@endif.
                    </p>
                @endif
                <div class="actions">
                    {{-- Focused so Enter (or a badge scanner's Enter) checks them out. --}}
                    <button type="button" class="btn btn-primary btn-lg" wire:click="checkOut"
                            x-init="$nextTick(() => $el.focus())">Check out</button>
                    @unless ($selfService)
                        <button type="button" class="btn btn-secondary" wire:click="startOver">Cancel</button>
                    @endunless
                </div>
                @break

            {{-- ===== Signed up but not yet approved (after their first visit) ===== --}}
    @case('pending')
        <section class="outcome outcome-warning">
            <h1>Hi {{ $this->volunteer?->first_name }}!</h1>
            <p class="lead">Your registration is waiting for a staff member to approve it. Please see a staff member before checking in.</p>
        </section>
        <div class="actions">
            <button type="button" class="btn btn-primary" wire:click="startOver">OK</button>
        </div>
        @break

    {{-- ===== Ministry ===== --}}
            @case('ministry')
                <h1>Where are you serving today, {{ $this->volunteer?->first_name }}?</h1>

                @if ($this->suggestedMinistries->isNotEmpty() && trim($ministrySearch) === '')
                    <h2 class="section-title">Your recent picks &amp; popular ministries</h2>
                    <div class="grid">
                        @foreach ($this->suggestedMinistries as $m)
                            {{-- The first one (their default ministry) is preselected: Enter picks it. --}}
                            <button type="button" wire:key="s-{{ $m->id }}" class="btn btn-choice btn-featured @if ($loop->first) selected @endif"
                                    @if ($loop->first) x-init="$nextTick(() => $el.focus())" @endif
                                    wire:click="chooseMinistry({{ $m->id }})">{{ $m->name }}@if ($m->id === $this->volunteer?->default_ministry_id)<span class="choice-tag">Your usual</span>@endif</button>
                        @endforeach
                    </div>
                @endif

                <input type="search" class="search-input search-small" wire:model.live.debounce.200ms="ministrySearch"
                       placeholder="Search all ministries…" aria-label="Search ministries">

                @foreach ($this->otherMinistries as $category => $ministries)
                    <h2 class="section-title">{{ $category }}</h2>
                    <div class="grid">
                        @foreach ($ministries as $m)
                            <button type="button" wire:key="m-{{ $m->id }}" class="btn btn-choice"
                                    wire:click="chooseMinistry({{ $m->id }})">{{ $m->name }}</button>
                        @endforeach
                    </div>
                @endforeach

                @if (! $selfService || count($this->people ?? []) > 1)
                    <div class="actions">
                        <button type="button" class="btn btn-secondary" wire:click="back">Back</button>
                    </div>
                @endif
                @break

            {{-- ===== Questions ===== --}}
            @case('questions')
                <h1>A few quick questions</h1>
                <ol class="questions">
                    @foreach ($this->questions as $q)
                        <li wire:key="q-{{ $q->id }}" class="question">
                            <p>{{ $q->question }}</p>
                            <div class="yesno">
                                <button type="button" wire:click="answer({{ $q->id }}, true)"
                                        @class(['btn', 'btn-choice', 'selected' => ($answers[$q->id] ?? null) === true])>Yes</button>
                                <button type="button" wire:click="answer({{ $q->id }}, false)"
                                        @class(['btn', 'btn-choice', 'selected' => ($answers[$q->id] ?? null) === false])>No</button>
                            </div>
                        </li>
                    @endforeach
                </ol>
                <div class="actions">
                    <button type="button" class="btn btn-secondary" wire:click="back">Back</button>
                    @if ($this->allAnswered())
                        <button type="button" class="btn btn-primary btn-lg" wire:click="complete">Check in</button>
                    @endif
                </div>
                @break

            {{-- ===== Done ===== --}}
            @case('done')
                <section @class(['outcome', 'outcome-'.($outcome['tone'] ?? 'success')])
                         @unless ($selfService) x-init="setTimeout(() => $wire.startOver(), {{ app(\App\Support\CheckInSettings::class)->kioskDoneSeconds() * 1000 }})" @endunless>
                    <h1>{{ $outcome['title'] ?? '' }}</h1>
                    <p class="lead">{{ $outcome['message'] ?? '' }}</p>
                </section>
                <div class="actions">
                    {{-- Focused so Enter finishes straight away. --}}
                    <button type="button" class="btn btn-primary" wire:click="startOver"
                            x-init="$nextTick(() => $el.focus())">Done</button>
                </div>
                @break
@endswitch
