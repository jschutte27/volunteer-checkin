<?php

namespace App\Services;

use App\Models\Ministry;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Support\ReportPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report queries. Hours count only completed visits that passed screening.
 * Visits belong to the period by their check-in time.
 */
class ReportService
{
    /**
     * "Only volunteers with hours" hides anyone under this: less than 3 minutes shows as 0.0 hours
     * (usually a check-in and straight back out).
     */
    public const MIN_MINUTES = 3;

    /** Countable visits in the period (optionally only some ministries). */
    public function visits(ReportPeriod $period): Builder
    {
        return Visit::query()
            ->countable()
            ->whereBetween('visits.checked_in_at', [$period->start, $period->end])
            ->when($period->ministryIds, fn (Builder $q, array $ids) => $q->whereIn('visits.ministry_id', $ids));
    }

    /**
     * @return array{visits: int, volunteers: int, minutes: int, days: int}
     */
    public function summary(ReportPeriod $period): array
    {
        $row = $this->visits($period)
            ->selectRaw('count(*) as visits, count(distinct volunteer_id) as volunteers, coalesce(sum(duration_minutes), 0) as minutes, count(distinct date(checked_in_at)) as days')
            ->toBase()
            ->first();

        return [
            'visits' => (int) $row->visits,
            'volunteers' => (int) $row->volunteers,
            'minutes' => (int) $row->minutes,
            'days' => (int) $row->days,
        ];
    }

    /**
     * Volunteers with hours in the period (or, with "only volunteers with hours" off, every
     * active volunteer as well), with visits, hours, days active, last visit.
     */
    public function volunteerTotals(ReportPeriod $period): Builder
    {
        $scope = fn ($q) => $q->countable()
            ->whereBetween('checked_in_at', [$period->start, $period->end])
            ->when($period->ministryIds, fn ($q, $ids) => $q->whereIn('ministry_id', $ids));

        return Volunteer::query()
            ->when(
                $period->withHoursOnly,
                fn ($q) => $q->where(Visit::query()
                    ->selectRaw('coalesce(sum(duration_minutes), 0)')
                    ->whereColumn('visits.volunteer_id', 'volunteers.id')
                    ->tap($scope), '>=', self::MIN_MINUTES),
                fn ($q) => $q->where(fn ($w) => $w->where('active', true)->orWhereHas('visits', $scope)),
            )
            ->withCount(['visits as period_visits' => $scope])
            ->withSum(['visits as period_minutes' => $scope], 'duration_minutes')
            ->withMax(['visits as period_last_visit' => $scope], 'checked_in_at')
            ->addSelect(['period_days' => Visit::query()
                ->selectRaw('count(distinct date(checked_in_at))')
                ->whereColumn('visits.volunteer_id', 'volunteers.id')
                ->tap($scope)]);
    }

    /** Ministries with visits in the period, with visits, unique volunteers, hours. */
    public function ministryTotals(ReportPeriod $period): Builder
    {
        $scope = fn ($q) => $q->countable()->whereBetween('checked_in_at', [$period->start, $period->end]);

        return Ministry::query()
            ->when($period->ministryIds, fn ($q, $ids) => $q->whereKey($ids))
            ->whereHas('visits', $scope)
            ->withCount(['visits as period_visits' => $scope])
            ->withSum(['visits as period_minutes' => $scope], 'duration_minutes')
            ->addSelect(['period_volunteers' => Visit::query()
                ->selectRaw('count(distinct volunteer_id)')
                ->whereColumn('visits.ministry_id', 'ministries.id')
                ->tap($scope)]);
    }

    /**
     * One row per volunteer and ministry with visits in the period: visits, hours, last visit.
     * The row key is the lowest visit id in the group, so tables can tell rows apart.
     */
    public function volunteerMinistryTotals(ReportPeriod $period): Builder
    {
        return $this->visits($period)
            ->join('volunteers', 'volunteers.id', '=', 'visits.volunteer_id')
            ->join('ministries', 'ministries.id', '=', 'visits.ministry_id')
            ->groupBy('visits.volunteer_id', 'visits.ministry_id', 'volunteers.first_name', 'volunteers.last_name', 'ministries.name')
            ->select([
                'visits.volunteer_id', 'visits.ministry_id',
                'volunteers.first_name', 'volunteers.last_name', 'ministries.name as ministry_name',
            ])
            ->selectRaw('min(visits.id) as id, count(*) as period_visits, coalesce(sum(visits.duration_minutes), 0) as period_minutes, max(visits.checked_in_at) as period_last_visit')
            ->when($period->withHoursOnly, fn ($q) => $q->havingRaw('sum(visits.duration_minutes) >= ?', [self::MIN_MINUTES]));
    }

    /**
     * One row per day that had visits.
     *
     * @return array<string, array{day: string, visits: int, volunteers: int, minutes: int}>
     */
    public function daily(ReportPeriod $period): array
    {
        return $this->visits($period)
            ->selectRaw('date(checked_in_at) as day, count(*) as visits, count(distinct volunteer_id) as volunteers, coalesce(sum(duration_minutes), 0) as minutes')
            ->groupByRaw('date(checked_in_at)')
            ->orderByRaw('date(checked_in_at) desc')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($r) => [(string) $r->day => [
                'day' => (string) $r->day,
                'visits' => (int) $r->visits,
                'volunteers' => (int) $r->volunteers,
                'minutes' => (int) $r->minutes,
            ]])
            ->all();
    }

    /**
     * Visits and hours for every day in the period (zero-filled), for charts.
     *
     * @return array{labels: list<string>, visits: list<int>, hours: list<float>}
     */
    public function dailySeries(ReportPeriod $period): array
    {
        $rows = $this->daily($period);
        $out = ['labels' => [], 'visits' => [], 'hours' => []];

        for ($d = $period->start; $d->lte($period->end); $d = $d->addDay()) {
            $key = $d->toDateString();
            $out['labels'][] = $d->format('M j');
            $out['visits'][] = $rows[$key]['visits'] ?? 0;
            $out['hours'][] = round(($rows[$key]['minutes'] ?? 0) / 60, 1);
        }

        return $out;
    }

    // ---- CSV exports ----------------------------------------------------

    public function visitsCsv(ReportPeriod $period): StreamedResponse
    {
        $query = Visit::query()
            ->with(['volunteer', 'ministry', 'kiosk', 'checkoutKiosk'])
            ->whereBetween('checked_in_at', [$period->start, $period->end])
            ->when($period->ministryIds, fn ($q, $ids) => $q->whereIn('ministry_id', $ids))
            ->orderBy('checked_in_at');

        return $this->csv("visits-{$period->fileSuffix()}.csv", [
            'Visit ID', 'Volunteer ID', 'First name', 'Last name', 'Ministry', 'Checked in', 'Checked out',
            'Hours', 'Hours only (no times)', 'Checked in via', 'Checked out by', 'Passed screening', 'Kiosk', 'Comment',
        ], function () use ($query) {
            foreach ($query->lazyById(500) as $v) {
                yield [
                    $v->id, $v->volunteer_id, $v->volunteer?->first_name, $v->volunteer?->last_name,
                    $v->ministry?->name, $v->checked_in_at?->format('Y-m-d H:i'), $v->checked_out_at?->format('Y-m-d H:i'),
                    $v->duration_minutes !== null ? round($v->duration_minutes / 60, 2) : null,
                    $v->hours_only ? 'Yes' : 'No',
                    $v->checkInLabel(), $v->checkOutLabel(), $v->passed_screening ? 'Yes' : 'No', $v->kiosk?->name, $v->comment,
                ];
            }
        });
    }

    public function volunteerTotalsCsv(ReportPeriod $period): StreamedResponse
    {
        $query = $this->volunteerTotals($period)->orderBy('last_name')->orderBy('first_name');

        return $this->csv("volunteer-hours-{$period->fileSuffix()}.csv", [
            'Volunteer ID', 'First name', 'Last name', 'Email', 'Visits', 'Days active', 'Hours', 'Last visit',
        ], function () use ($query) {
            foreach ($query->cursor() as $v) {
                yield [
                    $v->id, $v->first_name, $v->last_name, $v->email, $v->period_visits, $v->period_days,
                    round(($v->period_minutes ?? 0) / 60, 2), $v->period_last_visit,
                ];
            }
        });
    }

    public function ministryTotalsCsv(ReportPeriod $period): StreamedResponse
    {
        $query = $this->ministryTotals($period)->orderBy('name');

        return $this->csv("ministry-hours-{$period->fileSuffix()}.csv", [
            'Ministry', 'Category', 'Visits', 'Volunteers', 'Hours',
        ], function () use ($query) {
            foreach ($query->cursor() as $m) {
                yield [$m->name, $m->category, $m->period_visits, $m->period_volunteers, round(($m->period_minutes ?? 0) / 60, 2)];
            }
        });
    }

    public function volunteerMinistryTotalsCsv(ReportPeriod $period): StreamedResponse
    {
        $query = $this->volunteerMinistryTotals($period)
            ->orderBy('volunteers.last_name')->orderBy('volunteers.first_name')->orderBy('ministries.name');

        return $this->csv("volunteer-ministry-hours-{$period->fileSuffix()}.csv", [
            'Volunteer ID', 'First name', 'Last name', 'Ministry', 'Visits', 'Hours', 'Last visit',
        ], function () use ($query) {
            foreach ($query->toBase()->cursor() as $r) {
                yield [
                    $r->volunteer_id, $r->first_name, $r->last_name, $r->ministry_name, $r->period_visits,
                    round(($r->period_minutes ?? 0) / 60, 2), $r->period_last_visit,
                ];
            }
        });
    }

    public function dailyCsv(ReportPeriod $period): StreamedResponse
    {
        $rows = $this->daily($period);

        return $this->csv("daily-{$period->fileSuffix()}.csv", ['Date', 'Visits', 'Volunteers', 'Hours'], function () use ($rows) {
            foreach (array_reverse($rows) as $r) {
                yield [$r['day'], $r['visits'], $r['volunteers'], round($r['minutes'] / 60, 2)];
            }
        });
    }

    /**
     * @param  list<string>  $header
     * @param  callable(): iterable<array<int, mixed>>  $rows
     */
    private function csv(string $filename, array $header, callable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8
            fputcsv($out, $header, escape: '');
            foreach ($rows() as $row) {
                fputcsv($out, array_map(self::safeCell(...), $row), escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stop spreadsheet formula injection from names or comments. */
    public static function safeCell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
