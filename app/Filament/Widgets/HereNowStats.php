<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Visits\VisitResource;
use App\Models\Visit;
use App\Services\ReportService;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Dashboard: right now and the last week. */
class HereNowStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $reports = app(ReportService::class);
        $today = CarbonImmutable::today();
        $week = $reports->summary(new ReportPeriod($today->subDays(6)->startOfDay(), $today->endOfDay()));
        $month = $reports->summary(new ReportPeriod($today->subDays(29)->startOfDay(), $today->endOfDay()));

        return [
            Stat::make('Here now', Visit::open()->count())
                ->url(VisitResource::getUrl('index', ['tab' => 'here'])),
            Stat::make('Check-ins today', Visit::where('passed_screening', true)->where('checked_in_at', '>=', $today)->count()),
            Stat::make('Hours, last 7 days', number_format($week['minutes'] / 60, 1))
                ->description($week['visits'].' visits'),
            Stat::make('Active volunteers, last 30 days', $month['volunteers']),
        ];
    }
}
