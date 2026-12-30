<?php

namespace App\Services;

use App\Models\Ministry;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Support\CheckInSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Volunteers fixing their own recent check-ins on /me (when that setting is on):
 * change the ministry and times of a finished check-in, or add one they forgot.
 */
class SelfEditService
{
    public function __construct(private CheckInSettings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->selfEditEnabled();
    }

    /** Check-ins on or after this moment can be changed (start of the day, N days back). */
    public function earliest(): CarbonImmutable
    {
        return CarbonImmutable::today()->subDays($this->settings->selfEditDays() - 1);
    }

    /** The volunteer's finished check-ins they may change: recent, and not stopped by screening. */
    public function editable(Volunteer $volunteer): Builder
    {
        return Visit::query()
            ->where('volunteer_id', $volunteer->id)
            ->whereNotNull('checked_out_at')
            ->where('passed_screening', true)
            ->where('checked_in_at', '>=', $this->earliest());
    }

    public function canEdit(Volunteer $volunteer, Visit $visit): bool
    {
        return $this->enabled() && $this->editable($volunteer)->whereKey($visit->id)->exists();
    }

    /**
     * Save a change to $visit, or a new check-in when $visit is null. With $hours (e.g. "2.5"
     * or "2:30") instead of times, it's an "hours only" check-in: from midnight on $date.
     *
     * @throws ValidationException with messages keyed date / start / end / hours / ministry
     */
    public function save(Volunteer $volunteer, ?Visit $visit, ?int $ministryId, ?string $date, ?string $start, ?string $end, ?string $hours = null): Visit
    {
        if (! $this->enabled() || ($visit && ! $this->canEdit($volunteer, $visit))) {
            throw ValidationException::withMessages(['date' => 'This check-in can no longer be changed.']);
        }

        if (! $ministryId || ! Ministry::active()->whereKey($ministryId)->exists()) {
            throw ValidationException::withMessages(['ministry' => 'Please choose a ministry.']);
        }

        $hoursOnly = $hours !== null;
        [$in, $out] = $hoursOnly ? $this->hours($date, $hours) : $this->times($date, $start, $end);

        $others = Visit::where('volunteer_id', $volunteer->id)->when($visit, fn ($q) => $q->whereKeyNot($visit->id));
        if ($hoursOnly) {
            // No real times to compare: just keep the day's total possible.
            $dayMinutes = (clone $others)->whereNotNull('checked_out_at')
                ->whereBetween('checked_in_at', [$in->startOfDay(), $in->endOfDay()])->sum('duration_minutes');
            if ($dayMinutes + $in->diffInMinutes($out) > 24 * 60) {
                throw ValidationException::withMessages(['hours' => 'With your other check-ins that day, that\'s more than 24 hours.']);
            }
        } else {
            $overlap = (clone $others)->where('hours_only', false)
                ->where('checked_in_at', '<', $out)
                ->where(fn ($q) => $q->whereNull('checked_out_at')->orWhere('checked_out_at', '>', $in))
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['start' => 'That overlaps another of your check-ins.']);
            }
        }

        $visit ??= new Visit([
            'volunteer_id' => $volunteer->id,
            'check_in_method' => Visit::CHECKIN_SELF_ADDED,
            'checkout_method' => Visit::CHECKOUT_SELF,
            'passed_screening' => true,
        ]);
        $visit->fill([
            'ministry_id' => $ministryId,
            'checked_in_at' => $in,
            'checked_out_at' => $out,
            'hours_only' => $hoursOnly,
            'volunteer_edited_at' => now(),
        ])->save();

        // Keep "last seen" current when they add a later visit.
        Volunteer::whereKey($volunteer->id)
            ->where(fn ($q) => $q->whereNull('last_checked_in_at')->orWhere('last_checked_in_at', '<', $in))
            ->update(['last_checked_in_at' => $in, 'last_ministry_id' => $ministryId]);

        return $visit;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} midnight on $date, plus the hours */
    private function hours(?string $date, string $hours): array
    {
        $day = $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
            ? rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $date), null, false)
            : null;
        if (! $day) {
            throw ValidationException::withMessages(['date' => 'Please enter the date.']);
        }
        if ($day->lt($this->earliest())) {
            throw ValidationException::withMessages(['date' => 'Only the last '.$this->settings->selfEditDays().' days can be changed.']);
        }
        if ($day->isAfter(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['date' => 'The date can\'t be in the future.']);
        }

        $hours = trim($hours);
        $minutes = match (true) {
            (bool) preg_match('/^(\d{1,2}):([0-5]\d)$/', $hours, $m) => (int) $m[1] * 60 + (int) $m[2],
            is_numeric($hours) => (int) round((float) $hours * 60),
            default => null,
        };
        if ($minutes === null || $minutes < 1) {
            throw ValidationException::withMessages(['hours' => 'Please enter the number of hours, e.g. 2.5.']);
        }
        if ($minutes > $this->settings->autoCheckoutMinutes()) {
            throw ValidationException::withMessages(['hours' => 'That\'s longer than one visit can be ('
                .number_format($this->settings->autoCheckoutMinutes() / 60, 1).' hours).']);
        }

        return [$day, $day->addMinutes($minutes)];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function times(?string $date, ?string $start, ?string $end): array
    {
        $parse = function (?string $time) use ($date): ?CarbonImmutable {
            if (! $date || ! $time
                || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! preg_match('/^\d{1,2}:\d{2}$/', $time)) {
                return null;
            }
            try {
                return CarbonImmutable::createFromFormat('Y-m-d H:i', "{$date} {$time}") ?: null;
            } catch (\Throwable) {
                return null;
            }
        };

        $in = $parse($start);
        $out = $parse($end);

        if (! $in) {
            throw ValidationException::withMessages(['start' => 'Please enter the date and the time you arrived.']);
        }
        if (! $out) {
            throw ValidationException::withMessages(['end' => 'Please enter the time you left.']);
        }
        if ($in->lt($this->earliest())) {
            throw ValidationException::withMessages(['date' => 'Only the last '.$this->settings->selfEditDays().' days can be changed.']);
        }
        if ($out->lte($in)) {
            throw ValidationException::withMessages(['end' => 'The time you left must be after the time you arrived (same day).']);
        }
        if ($out->isFuture()) {
            throw ValidationException::withMessages(['end' => 'The time you left can\'t be in the future.']);
        }
        if ($in->diffInMinutes($out) > $this->settings->autoCheckoutMinutes()) {
            throw ValidationException::withMessages(['end' => 'That\'s longer than one visit can be ('
                .number_format($this->settings->autoCheckoutMinutes() / 60, 1).' hours).']);
        }

        return [$in, $out];
    }
}
