<?php

namespace App\Filament\Resources\Volunteers\Tables;

use App\Models\Volunteer;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Builder;
use Filament\Tables\Table;

class VolunteersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')->searchable()->sortable(),
                TextColumn::make('first_name')->searchable()->sortable(),
                TextColumn::make('cell_phone')->searchable()->toggleable(),
                TextColumn::make('email')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('badge_code')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('defaultMinistry.name')->label('Default ministry')->toggleable(),
                TextColumn::make('last_checked_in_at')->label('Last check-in')->since()->sortable(),
                TextColumn::make('approval')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Volunteer $record) => $record->isPendingApproval() ? 'Waiting for approval' : ($record->signed_up_at ? 'Signed up' : null))
                    ->color(fn (?string $state) => $state === 'Waiting for approval' ? 'warning' : 'gray')
                    ->placeholder(''),
                IconColumn::make('remote_login')->label('Remote sign-in')->boolean()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('active')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('active')->default(true),
                TernaryFilter::make('remote_login')->label('Remote sign-in'),
                TernaryFilter::make('approval')
                    ->label('Approval')
                    ->placeholder('All')
                    ->trueLabel('Waiting for approval')
                    ->falseLabel('Approved')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNull('approved_at'),
                        false: fn (Builder $query) => $query->whereNotNull('approved_at'),
                    ),
                SelectFilter::make('not_seen')
                    ->label('Not seen in')
                    ->options([30 => '30 days', 60 => '60 days', 90 => '90 days', 180 => '6 months', 365 => '1 year'])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $days) => $q
                        ->where(fn ($q) => $q->whereNull('last_checked_in_at')
                            ->orWhere('last_checked_in_at', '<', now()->subDays((int) $days))))),
            ])
            ->recordActions([
                Action::make('approve')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->visible(fn (Volunteer $record) => $record->isPendingApproval())
                    ->requiresConfirmation()
                    ->modalDescription('They signed up on the kiosk. Approving lets them keep checking in.')
                    ->action(fn (Volunteer $record) => $record->approve(auth()->user())),
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('approveSelected')
                    ->label('Approve selected')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->requiresConfirmation()
                    ->action(fn (Collection $records) => $records->filter->isPendingApproval()
                        ->each(fn (Volunteer $v) => $v->approve(auth()->user())))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }
}
