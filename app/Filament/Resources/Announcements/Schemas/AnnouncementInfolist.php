<?php

namespace App\Filament\Resources\Announcements\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class AnnouncementInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('title')->placeholder('-'),
                IconEntry::make('active')->boolean(),
                TextEntry::make('body')->html()->columnSpanFull(),
                TextEntry::make('updated_at')->dateTime(),
            ]);
    }
}
