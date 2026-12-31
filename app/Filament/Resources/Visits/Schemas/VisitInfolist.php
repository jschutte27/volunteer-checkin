<?php

namespace App\Filament\Resources\Visits\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VisitInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()->columnSpanFull()->columns(3)->schema([
                    TextEntry::make('volunteer.full_name')->label('Volunteer'),
                    TextEntry::make('ministry.name')->label('Ministry')->placeholder('-'),
                    TextEntry::make('kiosk.name')->label('Kiosk')->placeholder('Admin entry'),
                    TextEntry::make('checked_in_at')->dateTime()
                        ->formatStateUsing(fn ($record) => $record->hours_only ? $record->checked_in_at->format('M j, Y') : $record->checked_in_at->format('M j, Y g:i A')),
                    TextEntry::make('checked_out_at')->dateTime()->placeholder('Still here')
                        ->formatStateUsing(fn ($record) => $record->hours_only
                            ? 'Hours only: '.number_format($record->duration_minutes / 60, 2).' hours, no times given'
                            : $record->checked_out_at?->format('M j, Y g:i A')),
                    TextEntry::make('check_in_method')->label('Checked in via')->placeholder('-')
                        ->formatStateUsing(fn ($record) => $record->checkInLabel()),
                    TextEntry::make('checkout_method')->label('Checked out by')->placeholder('-')
                        ->formatStateUsing(fn ($record) => $record->checkOutLabel()),
                    IconEntry::make('passed_screening')->boolean(),
                    TextEntry::make('comment')->placeholder('-')->columnSpanFull(),
                ]),
                Section::make('Screening answers')->columnSpanFull()
                    ->visible(fn ($record) => $record->answers()->exists())
                    ->schema([
                        RepeatableEntry::make('answers')->hiddenLabel()->columns(3)->schema([
                            TextEntry::make('question')->columnSpan(2),
                            TextEntry::make('answer')
                                ->formatStateUsing(fn (bool $state) => $state ? 'Yes' : 'No')
                                ->badge()
                                ->color(fn ($record) => $record->answer === $record->expected_answer ? 'success' : 'danger'),
                        ]),
                    ]),
            ]);
    }
}
