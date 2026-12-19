<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsesReportPeriod;
use App\Services\ReportService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Reports: totals for the selected period. */
class PeriodStats extends StatsOverviewWidget
{
    use UsesReportPeriod;

    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $period = $this->period();
        $s = app(ReportService::class)->summary($period);

        return [
            Stat::make('Hours', self::hours($s['minutes']))->description($period->label()),
            Stat::make('Visits', number_format($s['visits'])),
            Stat::make('Volunteers', number_format($s['volunteers'])),
            Stat::make('Days with activity', number_format($s['days'])),
        ];
    }
}
