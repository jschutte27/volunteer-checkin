<?php

namespace App\Filament\Resources\Admins;

use App\Filament\Resources\Admins\Pages\CreateAdmin;
use App\Filament\Resources\Admins\Pages\EditAdmin;
use App\Filament\Resources\Admins\Pages\ListAdmins;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Who can use the admin panel, and which emails each admin wants.
 * Emails in ADMIN_EMAILS are always admins and can't be removed here.
 */
class AdminResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'admins';

    protected static ?string $modelLabel = 'admin';

    protected static ?string $pluralModelLabel = 'Admins';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 90;

    protected static ?string $recordTitleAttribute = 'email';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->admins();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('email')
                        ->label('Google email')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('is_admin', true))
                        ->disabled(fn (?User $record) => $record !== null)
                        ->helperText('They sign in with Google using this address.'),
                    TextInput::make('name')
                        ->maxLength(255)
                        ->helperText('Filled in from Google when they first sign in.'),
                ]),
            Section::make('Email notifications')
                ->columnSpanFull()
                ->schema([
                    Toggle::make('notify_signups')
                        ->label('New volunteer sign-ups')
                        ->helperText('Email when someone signs up on a kiosk.')
                        ->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('email')
            ->columns([
                TextColumn::make('name')->searchable()->placeholder('-'),
                TextColumn::make('email')->searchable()->sortable(),
                TextColumn::make('source')->badge()
                    ->state(fn (User $record) => $record->isOwner() ? 'ADMIN_EMAILS' : 'Added')
                    ->color(fn (string $state) => $state === 'Added' ? 'gray' : 'warning')
                    ->tooltip(fn (User $record) => $record->isOwner() ? 'Set in the app configuration; always an admin.' : null),
                IconColumn::make('notify_signups')->label('Sign-up emails')->boolean(),
                TextColumn::make('addedBy.email')->label('Added by')->placeholder('-')->toggleable(),
                TextColumn::make('last_login_at')->label('Last sign-in')->since()->sortable()->placeholder('Never'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->label('Remove')
                    ->modalHeading('Remove admin')
                    ->modalDescription('They will lose access to the admin panel right away.')
                    ->visible(fn (User $record) => static::canDelete($record))
                    ->using(fn (User $record) => $record->update(['is_admin' => false, 'notify_signups' => false])),
            ]);
    }

    /** Not yourself, and not someone listed in ADMIN_EMAILS. */
    public static function canDelete(Model $record): bool
    {
        return $record instanceof User
            && ! $record->isOwner()
            && $record->getKey() !== Auth::id();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAdmins::route('/'),
            'create' => CreateAdmin::route('/create'),
            'edit' => EditAdmin::route('/{record}/edit'),
        ];
    }
}
