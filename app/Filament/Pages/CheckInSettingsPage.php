<?php

namespace App\Filament\Pages;

use App\Support\CheckInSettings;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class CheckInSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 11;

    protected static ?string $navigationLabel = 'Check-in settings';

    protected static ?string $title = 'Check-in settings';

    protected static ?string $slug = 'settings/check-in';

    protected string $view = 'filament.pages.settings-form';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(CheckInSettings $settings): void
    {
        $this->form->fill([
            ...collect(CheckInSettings::FIELDS)->keys()->mapWithKeys(fn ($key) => [$key => $settings->get($key)])->all(),
            ...collect(CheckInSettings::TOGGLES)->keys()->mapWithKeys(fn ($key) => [$key => $settings->enabled($key)])->all(),
            ...collect(CheckInSettings::MESSAGES)->keys()->mapWithKeys(fn ($key) => [$key => $settings->customMessage($key)])->all(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $settings = app(CheckInSettings::class);

        $numbers = collect(CheckInSettings::FIELDS)->map(
            fn (array $f, string $key) => TextInput::make($key)
                ->label($f[1])
                ->helperText(rtrim($f[2].' Default: '.$settings->default($key).' '.$f[5]).'.')
                ->integer()
                ->required()
                ->minValue($f[3])
                ->maxValue($f[4])
                ->suffix($f[5] ?: null)
        );
        $toggles = collect(CheckInSettings::TOGGLES)->map(
            fn (array $f, string $key) => Toggle::make($key)->label($f[1])->helperText($f[2])
        );

        $messages = collect(CheckInSettings::MESSAGES)->map(
            fn (array $m, string $key) => (str_ends_with($key, '_title') ? TextInput::make($key) : Textarea::make($key)->rows(2))
                ->label($m[0])
                ->placeholder($m[1])
                ->helperText('Leave blank for the default: '.$m[1])
                ->maxLength($m[2])
        );

        $section = fn (string $name) => collect(CheckInSettings::FIELDS)->filter(fn ($f) => ($f[6] ?? null) === $name)->keys()
            ->merge(collect(CheckInSettings::TOGGLES)->filter(fn ($f) => $f[3] === $name)->keys());
        $audioKeys = $section('audio');
        $badgeKeys = $section('badges');
        $selfKeys = $section('self');

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Check-in and kiosks')->columnSpanFull()->columns(2)
                    ->schema($numbers->except([...$audioKeys, ...$badgeKeys, ...$selfKeys])->values()->all()),
                Section::make('Badges')->columnSpanFull()->columns(2)
                    ->schema([
                        ...$toggles->only($badgeKeys->all())->values()->all(),
                        ...$numbers->only($badgeKeys->all())->values()->all(),
                    ]),
                Section::make('Sign-up')->columnSpanFull()
                    ->description('New volunteers registering themselves on the kiosk.')
                    ->schema($toggles->only(['kiosk_signup_enabled', 'signup_requires_approval'])->values()->all()),
                Section::make('Volunteer sign-in')->columnSpanFull()
                    ->description('Volunteers open '.url('/me').', sign in with Google or an email code, and check in or out. Their volunteer record must have that email address.')
                    ->schema([
                        ...$toggles->only($selfKeys->all())->values()->all(),
                        ...$numbers->only($selfKeys->all())->values()->all(),
                    ]),
                Section::make('Messages')->columnSpanFull()->columns(2)
                    ->description('Shown on the kiosk and on /me after checking in or out, and read out loud when that is on. You can use '
                        .implode(', ', CheckInSettings::PLACEHOLDERS).'. A pending sign-up still gets a note that a staff member will confirm their registration.')
                    ->schema($messages->values()->all()),
                Section::make('Kiosk audio')->columnSpanFull()
                    ->description('Feedback after someone checks in or out. Some browsers only play sound after the screen has been touched once since the page loaded.')
                    ->columns(2)
                    ->schema([
                        ...$toggles->only($audioKeys->all())->values()->all(),
                        ...$numbers->only($audioKeys->all())->values()->all(),
                    ]),
            ]);
    }

    public function save(CheckInSettings $settings): void
    {
        foreach ($this->form->getState() as $key => $value) {
            if (array_key_exists($key, CheckInSettings::FIELDS)) {
                $settings->set($key, (int) $value);
            } elseif (array_key_exists($key, CheckInSettings::TOGGLES)) {
                $settings->setEnabled($key, (bool) $value);
            } elseif (array_key_exists($key, CheckInSettings::MESSAGES)) {
                $settings->setMessage($key, $value);
            }
        }

        Notification::make()->title('Settings saved')->success()->send();
    }
}
