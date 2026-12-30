<?php

namespace App\Http\Controllers;

use App\Models\Ministry;
use App\Services\ReportService;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin → Reports → Print: every report for the page's filters, all rows,
 * on a plain page meant for paper (or "Save as PDF").
 */
class ReportPrintController
{
    /** Section key => heading. The page has a checkbox for each. */
    public const SECTIONS = [
        'summary' => 'Totals',
        'volunteers' => 'Hours by volunteer',
        'volunteer_ministries' => 'Hours by volunteer and ministry',
        'ministries' => 'Hours by ministry',
        'daily' => 'By day',
    ];

    public function __invoke(Request $request, ReportService $reports): View
    {
        $period = ReportPeriod::fromFilters($request->query());

        return view('reports.print', [
            'period' => $period,
            'sections' => self::SECTIONS,
            'ministryNames' => $period->ministryIds
                ? Ministry::whereKey($period->ministryIds)->orderBy('name')->pluck('name')->all()
                : [],
            'summary' => $reports->summary($period),
            'volunteers' => $reports->volunteerTotals($period)->orderBy('last_name')->orderBy('first_name')->get(),
            // One row per volunteer and ministry; a volunteer appears once per ministry.
            'volunteerMinistries' => $reports->volunteerMinistryTotals($period)
                ->orderBy('volunteers.last_name')->orderBy('volunteers.first_name')->orderBy('ministries.name')
                ->orderBy('visits.volunteer_id')->orderBy('visits.ministry_id')
                ->toBase()->get(),
            'ministries' => $reports->ministryTotals($period)->orderByDesc('period_minutes')->orderBy('name')->get(),
            'daily' => array_reverse($reports->daily($period)),
        ]);
    }

    /** "Last, First"; just the last name when there's no first name (e.g. "Deleted volunteer"). */
    public static function name(object $row): string
    {
        return filled($row->first_name) ? "{$row->last_name}, {$row->first_name}" : (string) $row->last_name;
    }

    /** Hours with one decimal, as on screen. */
    public static function hours(?int $minutes): string
    {
        return number_format(($minutes ?? 0) / 60, 1);
    }
}
