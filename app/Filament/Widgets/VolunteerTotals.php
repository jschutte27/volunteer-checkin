<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\RemembersRowsPerPage;
use App\Filament\Resources\Volunteers\VolunteerResource;
use App\Filament\Widgets\Concerns\CollapsibleReport;
use App\Filament\Widgets\Concerns\UsesReportPeriod;
use App\Models\Volunteer;
use App\Services\ReportService;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class VolunteerTotals extends TableWidget
{
    use RemembersRowsPerPage;
    use CollapsibleReport;
    use UsesReportPeriod;

    public const HEADING = 'Hours by volunteer';

    protected string $view = 'filament.widgets.report-table';

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading($this->tableHeading())
            ->query(fn () => app(ReportService::class)->volunteerTotals($this->period()))
            ->defaultSort('period_minutes', 'desc')
            ->paginated([10, 25, 50, 100])
            ->columns([
                TextColumn::make('last_name')
                    ->label('Volunteer')
                    ->formatStateUsing(fn (Volunteer $record) => $record->full_name)
                    ->searchable(['first_name', 'last_name'])
                    ->sortable(['last_name', 'first_name']),
                TextColumn::make('period_minutes')->label('Hours')->sortable()
                    ->formatStateUsing(fn ($state) => self::hours((int) $state)),
                TextColumn::make('period_visits')->label('Visits')->sortable(),
                TextColumn::make('period_days')->label('Days active')->sortable(),
                TextColumn::make('period_last_visit')->label('Last visit')->dateTime('M j, Y')->sortable(),
            ])
            ->recordUrl(fn (Volunteer $record) => VolunteerResource::getUrl('view', ['record' => $record]))
            ->headerActions([
                Action::make('csv')
                    ->label('Download CSV')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->action(fn () => app(ReportService::class)->volunteerTotalsCsv($this->period())),
            ]);
    }
}
