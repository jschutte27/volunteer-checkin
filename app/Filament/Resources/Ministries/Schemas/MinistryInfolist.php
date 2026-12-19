<?php

namespace App\Filament\Resources\Ministries\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class MinistryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('name'),
                TextEntry::make('category')->placeholder('-'),
                TextEntry::make('sort_order'),
                IconEntry::make('active')->boolean(),
            ]);
    }
}
