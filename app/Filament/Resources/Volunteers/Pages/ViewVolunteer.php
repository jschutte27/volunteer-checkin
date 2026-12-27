<?php

namespace App\Filament\Resources\Volunteers\Pages;

use App\Filament\Resources\Volunteers\VolunteerResource;
use App\Models\Volunteer;
use App\Support\VolunteerSession;
use Filament\Notifications\Notification;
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
            Action::make('signOutPhones')
                ->label('Sign out everywhere')
                ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
                ->color('gray')
                ->visible(fn (Volunteer $record) => VolunteerSession::deviceCount($record->email) > 0)
                ->requiresConfirmation()
                ->modalDescription(fn (Volunteer $record) => 'Signs out every device signed in with '.$record->email
                    .' ('.VolunteerSession::deviceCount($record->email).' signed in). Anyone else sharing this email is signed out too. They can sign in again with Google or an email code.')
                ->action(function (Volunteer $record) {
                    $count = VolunteerSession::revokeAll($record->email);
                    Notification::make()->title("Signed out {$count} ".str('device')->plural($count))->success()->send();
                }),
            EditAction::make(),
        ];
    }
}
