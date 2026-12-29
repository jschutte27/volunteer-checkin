<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MinistryTotals;
use App\Filament\Widgets\DailyTotals;
use App\Filament\Widgets\PeriodStats;
use App\Filament\Widgets\VisitsChart;
use App\Filament\Widgets\VolunteerMinistryTotals;
use App\Filament\Widgets\VolunteerTotals;
use App\Models\Ministry;
use App\Services\ReportService;
use App\Support\ReportPeriod;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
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
                    Toggle::make('with_hours_only')
                        ->label('Only volunteers with hours')
                        ->helperText('Hides rows that would show 0.0 hours (under 3 minutes, usually a check-in and straight back out). Off: "Hours by volunteer" also lists active volunteers with no hours in the period.')
                        ->default(true)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public function getWidgets(): array
    {
        return [
            PeriodStats::class,
            VisitsChart::class,
            // Report tables start collapsed so the page stays short.
            VolunteerTotals::make(['collapsible' => true]),
            VolunteerMinistryTotals::make(['collapsible' => true]),
            MinistryTotals::make(['collapsible' => true]),
            DailyTotals::make(['collapsible' => true]),
        ];
    }

    /** The current filters as query parameters for the print page. */
    public function printQuery(): array
    {
        $f = $this->filters ?? [];

        return array_filter([
            'preset' => $f['preset'] ?? null,
            'from' => ($f['preset'] ?? null) === 'custom' ? ($f['from'] ?? null) : null,
            'until' => ($f['preset'] ?? null) === 'custom' ? ($f['until'] ?? null) : null,
            'ministry_ids' => array_values((array) ($f['ministry_ids'] ?? [])) ?: null,
            'with_hours_only' => ($f['with_hours_only'] ?? true) ? null : '0',
        ], fn ($v) => $v !== null && $v !== '');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn () => route('filament.admin.reports.print', $this->printQuery()))
                ->openUrlInNewTab(),
            Action::make('visitsCsv')
                ->label('Download all visits (CSV)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn () => app(ReportService::class)->visitsCsv(ReportPeriod::fromFilters($this->filters))),
        ];
    }
}
