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

            {{-- ===== Home: status, check in / out, recent check-ins ===== --}}
            @case('home')
                @php($visit = $this->volunteer?->openVisit)
                @php($tz = config('app.timezone'))
                <h1>Hi {{ $this->volunteer?->first_name }}!</h1>
                @if ($notice)
                    <p class="notice" role="status">{{ $notice }}</p>
                @endif

                @if ($visit)
                    <p class="lead">
                        You're checked in{{ $visit->ministry ? ' to '.$visit->ministry->name : '' }}
                        since <strong>{{ $visit->checked_in_at->timezone($tz)->format('g:i A') }}</strong>{{ $visit->checked_in_at->isToday() ? '' : ' on '.$visit->checked_in_at->timezone($tz)->format('M j') }}.
                    </p>
                    <div class="actions">
                        <button type="button" class="btn btn-primary btn-lg" wire:click="checkOut">Check out</button>
                        @if ($this->selfEditEnabled)
                            <span class="actions-or">or</span>
                            <button type="button" class="btn btn-secondary btn-lg" wire:click="addVisit">Manually Add Time</button>
                        @endif
                    </div>
                @else
                    <p class="lead">You're not checked in.</p>
                    <div class="actions">
                        <button type="button" class="btn btn-primary btn-lg" wire:click="startCheckIn">Check in</button>
                        @if ($this->selfEditEnabled)
                            <span class="actions-or">or</span>
                            <button type="button" class="btn btn-secondary btn-lg" wire:click="addVisit">Manually Add Time</button>
                        @endif
                    </div>
                @endif

                <h2 class="section-title">Your recent check-ins</h2>
                @if ($this->recentVisits->isEmpty())
                    <p class="hint">None yet.</p>
                @else
                    <table class="recent">
                        <thead><tr><th>Date</th><th>Ministry</th><th>Time</th><th class="n">Hours</th>@if ($this->selfEditEnabled)<th></th>@endif</tr></thead>
                        <tbody>
                        @foreach ($this->recentVisits as $v)
                            <tr wire:key="rv-{{ $v->id }}">
                                <td>{{ $v->checked_in_at->timezone($tz)->format('D, M j') }}</td>
                                <td>{{ $v->ministry?->name ?? '–' }}</td>
                                <td>
                                    @if ($v->hours_only)
                                        <span class="tag">hours only</span>
                                    @else
                                    {{ $v->checked_in_at->timezone($tz)->format('g:i A') }} –
                                    {{ $v->checked_out_at ? $v->checked_out_at->timezone($tz)->format('g:i A') : 'now' }}
                                    @endif
                                    @if ($v->checkout_method === \App\Models\Visit::CHECKOUT_AUTO)<span class="tag">auto check-out</span>@endif
                                    @if (! $v->passed_screening)<span class="tag">not checked in</span>@endif
                                </td>
                                <td class="n">{{ $v->checked_out_at && $v->passed_screening ? number_format(($v->duration_minutes ?? 0) / 60, 1) : '' }}</td>
                                @if ($this->selfEditEnabled)
                                    <td class="n">
                                        @if (in_array($v->id, $this->editableIds, true))
                                            <button type="button" class="btn btn-link" wire:click="editVisit({{ $v->id }})">Change</button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif

                @if ($this->people->count() > 1)
                    <div class="actions">
                        <button type="button" class="btn btn-secondary" wire:click="switchPerson">Not {{ $this->volunteer?->first_name }}?</button>
                    </div>
                @endif
                @break

            {{-- ===== Change or add a check-in (self-edit setting) ===== --}}
            @case('edit')
                <h1>{{ $editVisitId ? 'Change a check-in' : 'Add a check-in' }}</h1>
                <p class="hint">Check-ins from the last {{ app(\App\Support\CheckInSettings::class)->selfEditDays() }} days can be changed.</p>
                <form wire:submit="saveVisit" class="edit-form">
                    <label>Ministry
                        <select class="search-input search-small" wire:model="editMinistryId">
                            <option value="">Choose…</option>
                            @foreach ($this->ministryOptions as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('ministry')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <label>Date
                        <input type="date" class="search-input search-small" wire:model="editDate" max="{{ now()->format('Y-m-d') }}"
                               min="{{ app(\App\Services\SelfEditService::class)->earliest()->format('Y-m-d') }}">
                        @error('date')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <fieldset class="edit-mode">
                        <legend>How do you want to enter it?</legend>
                        <label><input type="radio" wire:model.live="editMode" value="times"> Start and end times</label>
                        <label><input type="radio" wire:model.live="editMode" value="hours"> Number of hours</label>
                    </fieldset>
                    @if ($editMode === 'hours')
                        <label>Hours
                            <input type="text" inputmode="decimal" class="search-input search-small" wire:model="editHours" placeholder="e.g. 2.5" autocomplete="off">
                            @error('hours')<span class="error">{{ $message }}</span>@enderror
                        </label>
                    @else
                    <div class="edit-times">
                        <label>Arrived
                            <input type="time" class="search-input search-small" wire:model="editStart">
                            @error('start')<span class="error">{{ $message }}</span>@enderror
                        </label>
                        <label>Left
                            <input type="time" class="search-input search-small" wire:model="editEnd">
                            @error('end')<span class="error">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    @endif
                    <div class="actions">
                        <button type="submit" class="btn btn-primary">Save</button>
                        <button type="button" class="btn btn-secondary" wire:click="cancelEdit">Cancel</button>
                    </div>
                </form>
                @break

            @default
                @include('livewire.partials.check-in-steps', ['selfService' => true])
        @endswitch

        @if (($summary = $this->hoursSummary) !== null && ! in_array($step, ['done', 'edit'], true))
            <div class="self-service-stats">
                <h2 class="section-title">Your hours</h2>
                <dl class="hours-summary">
                    @foreach ($summary as $label => $hours)
                        <div><dt>{{ $label }}</dt><dd>{{ $hours }}</dd></div>
                    @endforeach
                </dl>
            </div>
        @endif
    </main>

    <footer class="kiosk-footer">Signed in as {{ $signedInAs }}</footer>
</div>
