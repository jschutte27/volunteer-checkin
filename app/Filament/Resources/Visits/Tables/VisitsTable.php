<?php

namespace App\Filament\Resources\Visits\Tables;

use App\Models\Visit;
use App\Services\CheckInService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class VisitsTable
{
    /** Filter value for visits that have no check-out yet. */
    public const STILL_HERE = 'still_here';

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('checked_in_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['volunteer', 'ministry', 'kiosk']))
            ->poll('30s')
            ->columns([
                TextColumn::make('volunteer.last_name')
                    ->label('Volunteer')
                    ->formatStateUsing(fn (Visit $record) => $record->volunteer?->full_name)
                    ->searchable(['first_name', 'last_name'])
                    ->sortable(),
                TextColumn::make('ministry.name')->label('Ministry')->sortable()->placeholder('-'),
                // "Hours only" check-ins have no real times: show the day, and say so.
                TextColumn::make('checked_in_at')->dateTime('M j, g:i A')->sortable()
                    ->formatStateUsing(fn (Visit $record) => $record->checked_in_at->format($record->hours_only ? 'M j' : 'M j, g:i A')),
                TextColumn::make('checked_out_at')->dateTime('M j, g:i A')->sortable()->placeholder('Here now')
                    ->formatStateUsing(fn (Visit $record) => $record->hours_only ? 'Hours only' : $record->checked_out_at?->format('M j, g:i A')),
                TextColumn::make('duration')
                    ->state(function (Visit $record) {
                        $minutes = $record->checked_in_at->diffInMinutes($record->checked_out_at ?? now());
                        return sprintf('%d:%02d', intdiv((int) $minutes, 60), (int) $minutes % 60);
                    })
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('duration_minutes', $direction)),
                TextColumn::make('check_in_method')->label('In via')->badge()->placeholder('-')->toggleable()
                    ->formatStateUsing(fn (?string $state) => Visit::checkInMethods()[$state] ?? $state),
                TextColumn::make('checkout_method')->label('Out by')->badge()->placeholder('-')->toggleable()
                    ->formatStateUsing(fn (?string $state) => Visit::checkoutMethods()[$state] ?? $state),
                IconColumn::make('passed_screening')->label('Screening')->boolean()->toggleable(),
                TextColumn::make('kiosk.name')->label('Kiosk')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('volunteer_edited_at')->label('Changed by volunteer')->since()
                    ->dateTimeTooltip('M j, Y g:i A')->placeholder('')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('check_in_method')->label('Checked in via')->options(Visit::checkInMethods()),
                TernaryFilter::make('volunteer_edited')
                    ->label('Changed by the volunteer')
                    ->placeholder('All')
                    ->trueLabel('Changed or added by the volunteer')
                    ->falseLabel('Not changed')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('volunteer_edited_at'),
                        false: fn (Builder $query) => $query->whereNull('volunteer_edited_at'),
                    ),
                SelectFilter::make('checkout_method')
                    ->label('Out by')
                    ->multiple()
                    ->options([self::STILL_HERE => 'Still here'] + Visit::checkoutMethods())
                    ->query(function (Builder $query, array $data) {
                        $values = $data['values'] ?? [];
                        if ($values === []) {
                            return;
                        }
                        $methods = array_values(array_diff($values, [self::STILL_HERE]));
                        $query->where(fn (Builder $q) => $q
                            ->when($methods !== [], fn ($q) => $q->whereIn('checkout_method', $methods))
                            ->when(in_array(self::STILL_HERE, $values, true), fn ($q) => $q->orWhereNull('checked_out_at')));
                    }),
                Filter::make('duration')
                    ->schema([
                        TextInput::make('min_hours')->label('Duration at least (hours)')->numeric()->minValue(0)->step(0.25),
                        TextInput::make('max_hours')->label('Duration at most (hours)')->numeric()->minValue(0)->step(0.25),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when(is_numeric($data['min_hours'] ?? null), fn ($q) => $q->where('duration_minutes', '>=', (int) round($data['min_hours'] * 60)))
                        ->when(is_numeric($data['max_hours'] ?? null), fn ($q) => $q->where('duration_minutes', '<=', (int) round($data['max_hours'] * 60))))
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if (is_numeric($data['min_hours'] ?? null)) {
                            $indicators[] = Indicator::make("At least {$data['min_hours']} h")->removeField('min_hours');
                        }
                        if (is_numeric($data['max_hours'] ?? null)) {
                            $indicators[] = Indicator::make("At most {$data['max_hours']} h")->removeField('max_hours');
                        }

                        return $indicators;
                    }),
                SelectFilter::make('ministry')->label('Ministry')->relationship('ministry', 'name')->searchable()->preload(),
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from'),
                        DatePicker::make('until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('checked_in_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('checked_in_at', '<=', $d))),
            ])
            ->recordActions([
                Action::make('checkOut')
                    ->label('Check out')
                    ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
                    ->requiresConfirmation()
                    ->visible(fn (Visit $record) => $record->isOpen())
                    ->action(fn (Visit $record) => app(CheckInService::class)->checkOut($record, Visit::CHECKOUT_ADMIN)),
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('checkOutSelected')
                    ->label('Check out selected')
                    ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
                    ->requiresConfirmation()
                    ->action(fn (Collection $records) => $records->filter->isOpen()
                        ->each(fn (Visit $v) => app(CheckInService::class)->checkOut($v, Visit::CHECKOUT_ADMIN)))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }
}
