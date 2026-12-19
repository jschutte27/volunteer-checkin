<?php

namespace App\Filament\Resources\Kiosks\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class KioskForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->required()->maxLength(100),
            ]);
    }
}
