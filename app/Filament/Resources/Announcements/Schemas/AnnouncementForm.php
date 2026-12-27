<?php

namespace App\Filament\Resources\Announcements\Schemas;

use App\Models\Announcement;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class AnnouncementForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')->maxLength(255),
                Toggle::make('active')
                    ->helperText('The most recently updated active announcement is shown on the kiosk.')
                    ->default(true)->inline(false),
                RichEditor::make('body')
                    ->required()
                    ->toolbarButtons(['bold', 'italic', 'underline', 'textColor', 'h2', 'h3', 'bulletList', 'orderedList', 'link', 'undo', 'redo'])
                    // Pick from readable preset colors (incl. the theme color) or any custom color.
                    ->textColors(fn () => Announcement::textColors())
                    ->customTextColors()
                    ->columnSpanFull(),
            ]);
    }
}
