<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\RemembersRowsPerPage;
use App\Filament\Resources\Visits\VisitResource;
use App\Filament\Widgets\Concerns\CollapsibleReport;
use App\Filament\Widgets\Concerns\UsesReportPeriod;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class DailyTotals extends TableWidget
{
    use RemembersRowsPerPage;
    use CollapsibleReport;
    use UsesReportPeriod;

    public const HEADING = 'By day';

    protected string $view = 'filament.widgets.report-table';

    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading($this->tableHeading())
            ->records(fn () => app(ReportService::class)->daily($this->period()))
            ->paginated([10, 25, 50, 100])
            ->columns([
                TextColumn::make('day')->label('Date')
                    ->formatStateUsing(fn ($state) => CarbonImmutable::parse($state)->format('D, M j, Y')),
                TextColumn::make('minutes')->label('Hours')
                    ->formatStateUsing(fn ($state) => self::hours((int) $state)),
                TextColumn::make('visits')->label('Visits'),
                TextColumn::make('volunteers')->label('Volunteers'),
            ])
            ->recordUrl(fn (array $record) => VisitResource::getUrl('index', [
                'tab' => 'all',
                'filters' => ['date' => ['from' => $record['day'], 'until' => $record['day']]],
            ]))
            ->headerActions([
                Action::make('csv')
                    ->label('CSV')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->action(fn () => app(ReportService::class)->dailyCsv($this->period())),
            ]);
    }
}
