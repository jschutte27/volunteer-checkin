<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\RemembersRowsPerPage;
use App\Filament\Resources\Volunteers\VolunteerResource;
use App\Filament\Widgets\Concerns\CollapsibleReport;
use App\Filament\Widgets\Concerns\UsesReportPeriod;
use App\Models\Visit;
use App\Services\ReportService;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Hours for each volunteer in each ministry they served in during the period. */
class VolunteerMinistryTotals extends TableWidget
{
    use RemembersRowsPerPage;
    use CollapsibleReport;
    use UsesReportPeriod;

    public const HEADING = 'Hours by volunteer and ministry';

    protected string $view = 'filament.widgets.report-table';

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading($this->tableHeading())
            ->query(fn () => app(ReportService::class)->volunteerMinistryTotals($this->period()))
            // Grouped rows: no sort on visits.id (MariaDB rejects it); the group columns keep pages stable.
            ->defaultKeySort(false)
            ->defaultSort(fn (Builder $query) => $query
                ->orderBy('volunteers.last_name')->orderBy('volunteers.first_name')->orderBy('ministries.name')
                ->orderBy('visits.volunteer_id')->orderBy('visits.ministry_id'))
            ->paginated([10, 25, 50, 100])
            ->columns([
                TextColumn::make('last_name')
                    ->label('Volunteer')
                    ->formatStateUsing(fn (Visit $record) => trim("{$record->first_name} {$record->last_name}"))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $q) => $q
                        ->where('volunteers.first_name', 'like', "%{$search}%")
                        ->orWhere('volunteers.last_name', 'like', "%{$search}%")))
                    ->sortable(query: fn (Builder $query, string $direction) => $query
                        ->orderBy('volunteers.last_name', $direction)->orderBy('volunteers.first_name', $direction)),
                TextColumn::make('ministry_name')->label('Ministry')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('ministries.name', $direction)),
                TextColumn::make('period_minutes')->label('Hours')->sortable()
                    ->formatStateUsing(fn ($state) => self::hours((int) $state)),
                TextColumn::make('period_visits')->label('Visits')->sortable(),
                TextColumn::make('period_last_visit')->label('Last visit')->dateTime('M j, Y')->sortable(),
            ])
            ->recordUrl(fn (Visit $record) => VolunteerResource::getUrl('view', ['record' => $record->volunteer_id]))
            ->headerActions([
                Action::make('csv')
                    ->label('Download CSV')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->action(fn () => app(ReportService::class)->volunteerMinistryTotalsCsv($this->period())),
            ]);
    }
}
