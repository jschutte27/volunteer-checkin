<?php

namespace App\Filament\Resources\ScreeningQuestions\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class ScreeningQuestionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('question')->columnSpanFull(),
                TextEntry::make('expected_answer')->label('Answer that allows check-in')
                    ->formatStateUsing(fn (bool $state) => $state ? 'Yes' : 'No'),
                IconEntry::make('active')->boolean(),
                TextEntry::make('failure_message')->placeholder('Default message')->columnSpanFull(),
            ]);
    }
}
