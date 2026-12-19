<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MinistryTotals;
use App\Filament\Widgets\HereNowStats;
use App\Filament\Widgets\VisitsChart;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    public function getWidgets(): array
    {
        return [
            HereNowStats::class,
            VisitsChart::class,
            MinistryTotals::make(['columnSpan' => 'full']),
        ];
    }
}
