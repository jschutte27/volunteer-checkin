<?php

namespace App\Filament\Resources\Volunteers\Schemas;

use App\Models\Volunteer;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VolunteerInfolist
{
    private static function hours(Volunteer $volunteer, $since = null): string
    {
        $minutes = $volunteer->visits()->countable()
            ->when($since, fn ($q) => $q->where('checked_in_at', '>=', $since))
            ->sum('duration_minutes');

        return number_format($minutes / 60, 1);
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextEntry::make('full_name')->label('Name'),
                        TextEntry::make('email')->placeholder('-'),
                        IconEntry::make('remote_login')->label('Remote sign-in')->boolean(),
                        TextEntry::make('cell_phone')->placeholder('-'),
                        TextEntry::make('home_phone')->placeholder('-'),
                        TextEntry::make('emergency_contact_name')->placeholder('-'),
                        TextEntry::make('emergency_contact_phone')->placeholder('-'),
                        TextEntry::make('badge_code')->placeholder('-'),
                        IconEntry::make('active')->boolean(),
                        TextEntry::make('defaultMinistry.name')->label('Default ministry')->placeholder('-'),
                        TextEntry::make('lastMinistry.name')->label('Last ministry')->placeholder('-'),
                        TextEntry::make('last_checked_in_at')->label('Last check-in')->dateTime()->placeholder('Never'),
                        TextEntry::make('signed_up_at')->label('Signed up on kiosk')->dateTime()->placeholder('Added by staff'),
                        TextEntry::make('approved_at')->label('Approved')->dateTime()->placeholder('Waiting for approval')
                            ->color(fn ($state) => $state ? null : 'warning'),
                        TextEntry::make('approvedBy.email')->label('Approved by')->placeholder('-'),
                        TextEntry::make('comment')->placeholder('-')->columnSpanFull(),
                    ]),
                Section::make('Totals')->columnSpanFull()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('hours_12_months')->label('Hours, last 12 months')
                            ->state(fn (Volunteer $record) => self::hours($record, now()->subYear())),
                        TextEntry::make('hours_all_time')->label('Hours, all time')
                            ->state(fn (Volunteer $record) => self::hours($record)),
                        TextEntry::make('visits_all_time')->label('Visits, all time')
                            ->state(fn (Volunteer $record) => $record->visits()->countable()->count()),
                        TextEntry::make('first_visit')->label('First visit')
                            ->state(fn (Volunteer $record) => $record->visits()->min('checked_in_at'))
                            ->date()->placeholder('Never'),
                    ]),
            ]);
    }
}
