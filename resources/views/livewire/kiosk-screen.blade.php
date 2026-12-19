<div class="kiosk"
     x-data="kioskIdle({{ (int) $idleSeconds }}, @js($step))"
     x-on:pointerdown.window="touch()" x-on:keydown.window="touch()">

    <header class="kiosk-header">
        <div class="brand">
            <span class="brand-title">Volunteer Check-In</span>
            <span class="brand-tagline">Love. Serve. Connect.</span>
        </div>
        @if ($step !== 'start')
            <button type="button" class="btn btn-ghost" wire:click="resetKiosk">Start over</button>
        @endif
    </header>

    <main class="kiosk-main">
        @switch($step)

            {{-- ===== Start: scan or type a name ===== --}}
            @case('start')
                @if ($announcement)
                    <section class="announcement">
                        @if ($announcement->title)<h2>{{ $announcement->title }}</h2>@endif
                        <div class="announcement-body">{!! str($announcement->body)->sanitizeHtml() !!}</div>
                    </section>
                @endif

                <h1>Scan your badge or type your name</h1>
                <form wire:submit="submitSearch" class="search-form" autocomplete="off">
                    <input type="text" class="search-input" wire:model.live.debounce.200ms="search"
                           placeholder="First or last name…" x-init="$el.focus()" x-on:blur="refocus($el)"
                           autocapitalize="words" spellcheck="false" aria-label="Your name or badge code">
                </form>

                <ul class="choice-list">
                    @foreach ($this->matches as $match)
                        <li wire:key="v-{{ $match->id }}">
                            <button type="button" class="btn btn-choice" wire:click="selectVolunteer({{ $match->id }})">
                                {{ $match->first_name }} {{ $match->last_name }}
                            </button>
                        </li>
                    @endforeach
                </ul>
                @if (mb_strlen(trim($search)) >= 2 && $this->matches->isEmpty())
                    <p class="hint">No one found. Please check the spelling or ask a staff member for help.</p>
                @endif
                @break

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
                    <button type="button" class="btn btn-primary btn-lg" wire:click="checkOut">Check out</button>
                    <button type="button" class="btn btn-secondary" wire:click="resetKiosk">Cancel</button>
                </div>
                @break

            {{-- ===== Area ===== --}}
            @case('area')
                <h1>Where are you serving today, {{ $this->volunteer?->first_name }}?</h1>

                @if ($this->suggestedMinistries->isNotEmpty() && trim($ministrySearch) === '')
                    <h2 class="section-title">Your recent picks &amp; popular areas</h2>
                    <div class="grid">
                        @foreach ($this->suggestedMinistries as $m)
                            <button type="button" wire:key="s-{{ $m->id }}" class="btn btn-choice btn-featured"
                                    wire:click="chooseMinistry({{ $m->id }})">{{ $m->name }}</button>
                        @endforeach
                    </div>
                @endif

                <input type="search" class="search-input search-small" wire:model.live.debounce.200ms="ministrySearch"
                       placeholder="Search all areas…" aria-label="Search areas">

                @foreach ($this->otherMinistries as $category => $ministries)
                    <h2 class="section-title">{{ $category }}</h2>
                    <div class="grid">
                        @foreach ($ministries as $m)
                            <button type="button" wire:key="m-{{ $m->id }}" class="btn btn-choice"
                                    wire:click="chooseMinistry({{ $m->id }})">{{ $m->name }}</button>
                        @endforeach
                    </div>
                @endforeach

                <div class="actions">
                    <button type="button" class="btn btn-secondary" wire:click="back">Back</button>
                </div>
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
                <section @class(['outcome', 'outcome-'.($outcome['tone'] ?? 'success')]) x-init="setTimeout(() => $wire.resetKiosk(), 6000)">
                    <h1>{{ $outcome['title'] ?? '' }}</h1>
                    <p class="lead">{{ $outcome['message'] ?? '' }}</p>
                </section>
                <div class="actions">
                    <button type="button" class="btn btn-primary" wire:click="resetKiosk">Done</button>
                </div>
                @break
        @endswitch
    </main>

    <footer class="kiosk-footer">{{ $kioskName }}</footer>
</div>
