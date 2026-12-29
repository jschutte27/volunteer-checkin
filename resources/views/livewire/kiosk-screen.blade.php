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
                        <div class="announcement-body">{!! $announcement->bodyHtml() !!}</div>
                    </section>
                @endif

                <h1>Scan your badge or type your name</h1>
                {{-- Scanners send "Enter, code, Enter": an empty Enter is ignored, and the box is never locked
                     (wire:submit makes it read-only mid-request, which would swallow the scanned digits). --}}
                <form x-on:submit.prevent="const term = $refs.search.value.trim(); if (term !== '') $wire.submitSearch(term)"
                      class="search-form" autocomplete="off">
                    <input type="text" class="search-input" x-ref="search" wire:model.live.debounce.200ms="search"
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
                    <p class="hint">No one found. Please check the spelling{{ $this->signupEnabled() ? ', or sign up below if this is your first time' : '' }}.</p>
                @endif

                @if ($this->signupEnabled())
                    <div class="signup-cta">
                        <button type="button" class="btn btn-secondary btn-lg" wire:click="startSignup">New here? Sign up</button>
                    </div>
                @endif
                @break

            {{-- ===== Sign-up: similar volunteers already exist ===== --}}
            @case('signup-match')
                <h1>Is one of these you?</h1>
                <p class="lead">We found people with a similar name. If one is you, choose it so your hours stay together.</p>
                <ul class="choice-list">
                    @foreach ($this->signupMatches as $match)
                        <li wire:key="sm-{{ $match->id }}">
                            <button type="button" class="btn btn-choice" wire:click="useExistingVolunteer({{ $match->id }})">
                                Yes, I'm {{ $match->first_name }} {{ $match->last_name }}
                            </button>
                        </li>
                    @endforeach
                </ul>
                <div class="actions">
                    <button type="button" class="btn btn-primary btn-lg" wire:click="confirmNewVolunteer">
                        No, I'm new: sign me up as {{ $firstName }} {{ $lastName }}
                    </button>
                </div>
                @break

            {{-- ===== New volunteer sign-up ===== --}}
            @case('signup')
                <h1>Welcome! Let's get you signed up</h1>
                <form wire:submit="submitSignup" class="signup-form" autocomplete="off">
                    <div class="field-row">
                        <label>First name
                            <input type="text" class="search-input search-small" wire:model="firstName" autocapitalize="words" x-init="$el.focus()" required maxlength="100">
                            @error('firstName')<span class="error">{{ $message }}</span>@enderror
                        </label>
                        <label>Last name
                            <input type="text" class="search-input search-small" wire:model="lastName" autocapitalize="words" required maxlength="100">
                            @error('lastName')<span class="error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <div class="field-row">
                        <label>Email <span class="optional">(optional)</span>
                            <input type="email" class="search-input search-small" wire:model="email" autocapitalize="off" spellcheck="false" maxlength="255">
                            @error('email')<span class="error">{{ $message }}</span>@enderror
                        </label>
                        <label>Cell phone <span class="optional">(optional)</span>
                            <input type="tel" class="search-input search-small" wire:model="phone" maxlength="50">
                            @error('phone')<span class="error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <div class="actions">
                        <button type="button" class="btn btn-secondary" wire:click="startOver">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-lg">Continue</button>
                    </div>
                </form>
                @break

            @default
                @include('livewire.partials.check-in-steps', ['selfService' => false])
        @endswitch
    </main>

    <footer class="kiosk-footer">{{ $kioskName }}</footer>
</div>
