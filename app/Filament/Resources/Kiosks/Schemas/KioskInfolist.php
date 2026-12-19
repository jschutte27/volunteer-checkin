<?php

namespace App\Filament\Resources\Kiosks\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class KioskInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('name'),
                TextEntry::make('status')->badge()
                    ->state(fn ($record) => $record->isUsable() ? 'Active' : ($record->revoked_at ? 'Revoked' : 'Expired'))
                    ->color(fn (string $state) => $state === 'Active' ? 'success' : 'danger'),
                TextEntry::make('pairedBy.email')->label('Paired by')->placeholder('-'),
                TextEntry::make('paired_at')->dateTime()->placeholder('-'),
                TextEntry::make('last_seen_at')->dateTime()->placeholder('-'),
                TextEntry::make('last_ip')->label('Last IP')->placeholder('-'),
                TextEntry::make('expires_at')->dateTime()->placeholder('-'),
                TextEntry::make('revoked_at')->dateTime()->placeholder('-'),
            ]);
    }
}
