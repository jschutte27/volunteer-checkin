<?php

namespace App\Filament\Resources\Volunteers;

use App\Filament\Resources\Volunteers\Pages\CreateVolunteer;
use App\Filament\Resources\Volunteers\Pages\EditVolunteer;
use App\Filament\Resources\Volunteers\Pages\ListVolunteers;
use App\Filament\Resources\Volunteers\Pages\ViewVolunteer;
use App\Filament\Resources\Volunteers\RelationManagers\VisitsRelationManager;
use App\Filament\Resources\Volunteers\Schemas\VolunteerForm;
use App\Filament\Resources\Volunteers\Schemas\VolunteerInfolist;
use App\Filament\Resources\Volunteers\Tables\VolunteersTable;
use App\Models\Volunteer;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

use function Filament\Support\original_request;

class VolunteerResource extends Resource
{
    protected static ?string $model = Volunteer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $recordTitleAttribute = 'full_name';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Volunteers';

    public static function form(Schema $schema): Schema
    {
        return VolunteerForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return VolunteerInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VolunteersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            VisitsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVolunteers::route('/'),
            'create' => CreateVolunteer::route('/create'),
            'view' => ViewVolunteer::route('/{record}'),
            'edit' => EditVolunteer::route('/{record}/edit'),
        ];
    }

    /** Kiosk sign-ups waiting for approval. */
    public static function pendingCount(): int
    {
        return Volunteer::active()->pendingApproval()->count();
    }

    /**
     * "Volunteers", plus a "Waiting for approval (N)" item right below it while
     * kiosk sign-ups are waiting. Clicking that opens the list filtered to them.
     */
    public static function getNavigationItems(): array
    {
        $onPendingTab = fn (): bool => original_request()->routeIs(static::getRouteBaseName().'.index')
            && original_request()->query('tab') === 'pending';

        [$volunteers] = parent::getNavigationItems();
        $volunteers->isActiveWhen(fn (): bool => original_request()->routeIs(static::getNavigationItemActiveRoutePattern()) && ! $onPendingTab());

        return [
            $volunteers,
            NavigationItem::make('Waiting for approval')
                ->key(static::class.'.pending')
                ->group(static::getNavigationGroup())
                ->icon(Heroicon::OutlinedClock)
                ->badge(fn (): string => (string) static::pendingCount(), color: 'warning')
                ->badgeTooltip('Kiosk sign-ups waiting for approval')
                ->sort(static::getNavigationSort())
                ->url(static::getUrl('index', ['tab' => 'pending']))
                ->isActiveWhen($onPendingTab)
                ->visible(fn (): bool => static::pendingCount() > 0),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['first_name', 'last_name', 'cell_phone', 'badge_code'];
    }
}
