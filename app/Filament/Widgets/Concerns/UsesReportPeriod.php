<?php

namespace App\Filament\Widgets\Concerns;

use App\Support\ReportPeriod;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/**
 * Widgets on the Reports page follow its date/ministry filters. On the dashboard
 * (no filters) they show the last 30 days.
 */
trait UsesReportPeriod
{
    use InteractsWithPageFilters;

    protected function period(): ReportPeriod
    {
        return ReportPeriod::fromFilters($this->pageFilters);
    }

    protected static function hours(?int $minutes): string
    {
        return number_format(($minutes ?? 0) / 60, 1);
    }
}
