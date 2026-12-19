<?php

namespace App\Filament\Resources\ScreeningQuestions\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ScreeningQuestionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Textarea::make('question')->required()->maxLength(500)->columnSpanFull(),
                ToggleButtons::make('expected_answer')
                    ->label('Answer that allows check-in')
                    ->boolean()
                    ->grouped()
                    ->default(false)
                    ->required(),
                Toggle::make('active')->default(true)->inline(false),
                Textarea::make('failure_message')
                    ->label('Message if answered differently')
                    ->helperText('Shown and read aloud on the kiosk. Leave empty to use the default message.')
                    ->maxLength(500)
                    ->columnSpanFull(),
                TextInput::make('sort_order')->numeric()->default(0),
            ]);
    }
}
