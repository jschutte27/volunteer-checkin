<?php

namespace App\Filament\Resources\Kiosks;

use App\Filament\Resources\Kiosks\Pages\EditKiosk;
use App\Filament\Resources\Kiosks\Pages\ListKiosks;
use App\Filament\Resources\Kiosks\Pages\ViewKiosk;
use App\Filament\Resources\Kiosks\Schemas\KioskForm;
use App\Filament\Resources\Kiosks\Schemas\KioskInfolist;
use App\Filament\Resources\Kiosks\Tables\KiosksTable;
use App\Models\Kiosk;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class KioskResource extends Resource
{
    protected static ?string $model = Kiosk::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Kiosks';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    public static function form(Schema $schema): Schema
    {
        return KioskForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return KioskInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return KiosksTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKiosks::route('/'),
            'view' => ViewKiosk::route('/{record}'),
            'edit' => EditKiosk::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        // Kiosks are added by scanning the QR code on the kiosk's screen.
        return false;
    }
}
