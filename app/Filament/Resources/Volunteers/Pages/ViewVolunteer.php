<?php

namespace App\Filament\Resources\Volunteers\Pages;

use App\Filament\Resources\Volunteers\VolunteerResource;
use App\Models\Volunteer;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Resources\Pages\ViewRecord;

class ViewVolunteer extends ViewRecord
{
    protected static string $resource = VolunteerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->visible(fn (Volunteer $record) => $record->isPendingApproval())
                ->requiresConfirmation()
                ->modalDescription('They signed up on the kiosk. Approving lets them keep checking in.')
                ->action(fn (Volunteer $record) => $record->approve(auth()->user())),
            EditAction::make(),
        ];
    }
}
