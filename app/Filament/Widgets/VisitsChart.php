<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsesReportPeriod;
use App\Services\ReportService;
use Filament\Widgets\ChartWidget;

class VisitsChart extends ChartWidget
{
    use UsesReportPeriod;

    protected static ?int $sort = 2;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    public function getHeading(): ?string
    {
        return 'Visits and hours per day · '.$this->period()->label();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $series = app(ReportService::class)->dailySeries($this->period());

        return [
            'labels' => $series['labels'],
            'datasets' => [
                [
                    'label' => 'Visits',
                    'data' => $series['visits'],
                    'backgroundColor' => 'rgba(190, 18, 60, 0.75)',
                    'yAxisID' => 'y',
                ],
                [
                    'type' => 'line',
                    'label' => 'Hours',
                    'data' => $series['hours'],
                    'borderColor' => 'rgba(37, 99, 235, 0.9)',
                    'backgroundColor' => 'rgba(37, 99, 235, 0.9)',
                    'tension' => 0.3,
                    'yAxisID' => 'y1',
                ],
            ],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => ['beginAtZero' => true, 'position' => 'left', 'title' => ['display' => true, 'text' => 'Visits'], 'ticks' => ['precision' => 0]],
                'y1' => ['beginAtZero' => true, 'position' => 'right', 'grid' => ['drawOnChartArea' => false], 'title' => ['display' => true, 'text' => 'Hours']],
            ],
        ];
    }
}
