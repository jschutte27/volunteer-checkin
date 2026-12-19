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
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class VisitsTable
{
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
                TextColumn::make('checked_in_at')->dateTime('M j, g:i A')->sortable(),
                TextColumn::make('checked_out_at')->dateTime('M j, g:i A')->sortable()->placeholder('Here now'),
                TextColumn::make('duration')
                    ->state(function (Visit $record) {
                        $minutes = $record->checked_in_at->diffInMinutes($record->checked_out_at ?? now());
                        return sprintf('%d:%02d', intdiv((int) $minutes, 60), (int) $minutes % 60);
                    }),
                TextColumn::make('check_in_method')->label('In via')->badge()->placeholder('-')->toggleable()
                    ->formatStateUsing(fn (?string $state) => [
                        Visit::CHECKIN_KIOSK => 'Kiosk',
                        Visit::CHECKIN_SELF => 'Phone',
                        Visit::CHECKIN_ADMIN => 'Admin',
                    ][$state] ?? $state),
                TextColumn::make('checkout_method')->label('Out by')->badge()->placeholder('-')->toggleable(),
                IconColumn::make('passed_screening')->label('Screening')->boolean()->toggleable(),
                TextColumn::make('kiosk.name')->label('Kiosk')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('check_in_method')->label('Checked in via')->options([
                    Visit::CHECKIN_KIOSK => 'Kiosk',
                    Visit::CHECKIN_SELF => 'Phone',
                    Visit::CHECKIN_ADMIN => 'Admin',
                ]),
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
