<?php

namespace App\Filament\Resources\Ministries\Schemas;

use App\Models\Ministry;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class MinistryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->required()->unique(ignoreRecord: true)->maxLength(255),
                TextInput::make('category')
                    ->helperText('Groups areas on the kiosk, for example "Food pantry" or "Office".')
                    ->datalist(fn () => Ministry::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all())
                    ->maxLength(255),
                TextInput::make('sort_order')->numeric()->default(0),
                Toggle::make('active')->default(true)->inline(false),
            ]);
    }
}
