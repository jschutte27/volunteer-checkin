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
     * Save a change to $visit, or a new check-in when $visit is null.
     *
     * @throws ValidationException with messages keyed date / start / end / ministry
     */
    public function save(Volunteer $volunteer, ?Visit $visit, ?int $ministryId, ?string $date, ?string $start, ?string $end): Visit
    {
        if (! $this->enabled() || ($visit && ! $this->canEdit($volunteer, $visit))) {
            throw ValidationException::withMessages(['date' => 'This check-in can no longer be changed.']);
        }

        if (! $ministryId || ! Ministry::active()->whereKey($ministryId)->exists()) {
            throw ValidationException::withMessages(['ministry' => 'Please choose a ministry.']);
        }

        [$in, $out] = $this->times($date, $start, $end);

        $overlap = Visit::where('volunteer_id', $volunteer->id)
            ->when($visit, fn ($q) => $q->whereKeyNot($visit->id))
            ->where('checked_in_at', '<', $out)
            ->where(fn ($q) => $q->whereNull('checked_out_at')->orWhere('checked_out_at', '>', $in))
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['start' => 'That overlaps another of your check-ins.']);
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
            'volunteer_edited_at' => now(),
        ])->save();

        // Keep "last seen" current when they add a later visit.
        Volunteer::whereKey($volunteer->id)
            ->where(fn ($q) => $q->whereNull('last_checked_in_at')->orWhere('last_checked_in_at', '<', $in))
            ->update(['last_checked_in_at' => $in, 'last_ministry_id' => $ministryId]);

        return $visit;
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
