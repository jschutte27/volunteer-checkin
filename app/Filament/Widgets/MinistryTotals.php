<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\RemembersRowsPerPage;
use App\Filament\Widgets\Concerns\CollapsibleReport;
use App\Filament\Widgets\Concerns\UsesReportPeriod;
use App\Services\ReportService;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class MinistryTotals extends TableWidget
{
    use RemembersRowsPerPage;
    use CollapsibleReport;
    use UsesReportPeriod;

    public const HEADING = 'Hours by ministry';

    protected string $view = 'filament.widgets.report-table';

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading($this->tableHeading())
            ->query(fn () => app(ReportService::class)->ministryTotals($this->period()))
            ->defaultSort('period_minutes', 'desc')
            ->paginated([10, 25, 50, 100])
            ->columns([
                TextColumn::make('name')->label('Ministry')->sortable()
                    ->description(fn ($record) => $record->category),
                TextColumn::make('period_minutes')->label('Hours')->sortable()
                    ->formatStateUsing(fn ($state) => self::hours((int) $state)),
                TextColumn::make('period_visits')->label('Visits')->sortable(),
                TextColumn::make('period_volunteers')->label('Volunteers')->sortable(),
            ])
            ->headerActions([
                Action::make('csv')
                    ->label('CSV')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->action(fn () => app(ReportService::class)->ministryTotalsCsv($this->period())),
            ]);
    }
}
