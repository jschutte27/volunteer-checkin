<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MinistryTotals;
use App\Filament\Widgets\DailyTotals;
use App\Filament\Widgets\PeriodStats;
use App\Filament\Widgets\VisitsChart;
use App\Filament\Widgets\VolunteerTotals;
use App\Models\Ministry;
use App\Services\ReportService;
use App\Support\ReportPeriod;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class Reports extends BaseDashboard
{
    use HasFiltersForm;

    protected static string $routePath = 'reports';

    protected static ?string $title = 'Reports';

    protected static ?string $navigationLabel = 'Reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 0;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            // The dashboard filter form is a multi-column grid; span it all and
            // lay out our own columns so the fields get a sensible width.
            Section::make()
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 6])
                ->schema([
                    Select::make('preset')
                        ->label('Period')
                        ->options(ReportPeriod::PRESETS)
                        ->default('last_30')
                        ->selectablePlaceholder(false)
                        ->columnSpan(['md' => 2]),
                    DatePicker::make('from')
                        ->visible(fn (Get $get) => $get('preset') === 'custom')
                        ->maxDate(now())
                        ->columnSpan(['md' => 1]),
                    DatePicker::make('until')
                        ->visible(fn (Get $get) => $get('preset') === 'custom')
                        ->maxDate(now())
                        ->columnSpan(['md' => 1]),
                    Select::make('ministry_ids')
                        ->label('Ministries')
                        ->multiple()
                        ->placeholder('All ministries')
                        ->options(fn () => Ministry::ordered()->pluck('name', 'id'))
                        ->searchable()
                        ->preload()
                        ->columnSpan(fn (Get $get) => ['md' => $get('preset') === 'custom' ? 2 : 4]),
                ]),
        ]);
    }

    public function getWidgets(): array
    {
        return [
            PeriodStats::class,
            VisitsChart::class,
            VolunteerTotals::class,
            MinistryTotals::class,
            DailyTotals::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('visitsCsv')
                ->label('Download all visits (CSV)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn () => app(ReportService::class)->visitsCsv(ReportPeriod::fromFilters($this->filters))),
        ];
    }
}
