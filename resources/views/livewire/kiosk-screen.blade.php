<div class="kiosk"
     x-data="kioskIdle({{ (int) $idleSeconds }}, @js($step))"
     x-on:pointerdown.window="touch()" x-on:keydown.window="touch()">

    <header class="kiosk-header">
        @include('partials.brand')
        @if ($step !== 'start')
            <button type="button" class="btn btn-ghost" wire:click="startOver">Start over</button>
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

            @default
                @include('livewire.partials.check-in-steps', ['selfService' => false])
        @endswitch
    </main>

    <footer class="kiosk-footer">{{ $kioskName }}</footer>
</div>
