<?php

namespace App\Filament\Resources\Volunteers\Tables;

use App\Models\Ministry;
use App\Models\Visit;
use App\Models\Volunteer;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Actions\EditAction;
use Filament\Support\Enums\Width;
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
                    ->visible(fn () => Volunteer::pendingApproval()->exists())
                    ->requiresConfirmation()
                    ->action(fn (Collection $records) => $records->filter->isPendingApproval()
                        ->each(fn (Volunteer $v) => $v->approve(auth()->user())))
                    ->deselectRecordsAfterCompletion(),
                BulkActionGroup::make([
                    self::setField('setRemoteLogin', 'Set remote sign-in on or off', Heroicon::OutlinedDevicePhoneMobile,
                        Toggle::make('remote_login')->label('Allow remote sign-in')->default(true)
                            ->helperText('Off also signs them out of their own devices. The kiosk works either way.')),
                    self::setField('setDefaultMinistry', 'Set default ministry', Heroicon::OutlinedRectangleStack,
                        Select::make('default_ministry_id')->label('Default ministry')
                            ->options(fn () => Ministry::active()->ordered()->pluck('name', 'id'))
                            ->searchable()
                            ->placeholder('None (clear it)')),
                    self::setField('setActive', 'Set active or inactive', Heroicon::OutlinedCheckCircle,
                        Toggle::make('active')->default(true)
                            ->helperText('Inactive volunteers can\'t check in and are hidden from the list by default. Their hours stay in reports.')),
                    DeleteBulkAction::make()
                        // One at a time, so each volunteer's check-ins move to "Deleted volunteer" first.
                        ->fetchSelectedRecords()
                        ->modalDescription(function (Collection $records): string {
                            $records = $records->reject->placeholder;
                            $visits = Visit::whereIn('volunteer_id', $records->modelKeys());
                            $count = (clone $visits)->count();
                            $hours = number_format((int) (clone $visits)->sum('duration_minutes') / 60, 1);

                            return $count === 0
                                ? 'They have no check-ins.'
                                : "Their {$count} check-ins ({$hours} hours) are kept under \"".Volunteer::DELETED_NAME.'", so the hours stay in reports, but no longer show who served.';
                        }),
                ])->label('Bulk edit')->button()
                    ->dropdownWidth(Width::ExtraSmall), // wide enough for "Set remote sign-in on or off" on one line
            ]);
    }

    /** A bulk action that sets one field on every selected volunteer. */
    private static function setField(string $name, string $label, Heroicon $icon, Toggle|Select $field): BulkAction
    {
        return BulkAction::make($name)
            ->label($label)
            ->icon($icon)
            ->modalHeading(fn (Collection $records) => "{$label} for {$records->count()} volunteers")
            ->modalSubmitActionLabel('Save')
            ->schema([$field])
            ->action(function (Collection $records, array $data) use ($field): void {
                $records = $records->reject->placeholder; // "Deleted volunteer" stays as it is
                $key = $field->getName();
                // A plain update: changes only this field (no badge numbering or other save hooks).
                $count = Volunteer::whereKey($records->modelKeys())->update([$key => $data[$key] ?? null]);
                Notification::make()->title("Updated {$count} volunteers")->success()->send();
            })
            ->deselectRecordsAfterCompletion();
    }
}
