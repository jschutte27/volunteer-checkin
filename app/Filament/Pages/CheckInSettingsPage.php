<?php

namespace App\Filament\Pages;

use App\Support\CheckInSettings;
use BackedEnum;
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
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $settings = app(CheckInSettings::class);

        $numbers = collect(CheckInSettings::FIELDS)->map(
            fn (array $f, string $key) => TextInput::make($key)
                ->label($f[1])
                ->helperText($f[2].' Default: '.$settings->default($key).' '.$f[5].'.')
                ->integer()
                ->required()
                ->minValue($f[3])
                ->maxValue($f[4])
                ->suffix($f[5])
        );
        $toggles = collect(CheckInSettings::TOGGLES)->map(
            fn (array $f, string $key) => Toggle::make($key)->label($f[1])->helperText($f[2])
        );

        $audioKeys = collect(CheckInSettings::FIELDS)->filter(fn ($f) => ($f[6] ?? null) === 'audio')->keys()
            ->merge(collect(CheckInSettings::TOGGLES)->filter(fn ($f) => $f[3] === 'audio')->keys());

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Check-in and kiosks')->columnSpanFull()->columns(2)
                    ->schema($numbers->except($audioKeys->all())->values()->all()),
                Section::make('Sign-up')->columnSpanFull()
                    ->description('New volunteers registering themselves on the kiosk.')
                    ->schema($toggles->only(['kiosk_signup_enabled', 'signup_requires_approval'])->values()->all()),
                Section::make('Volunteer self check-in')->columnSpanFull()
                    ->description('Volunteers open '.url('/me').' on their phone, sign in with Google or an emailed code, and check in or out. Their volunteer record must have that email address.')
                    ->schema($toggles->only(['self_check_in_enabled', 'email_code_sign_in_enabled'])->values()->all()),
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
            }
        }

        Notification::make()->title('Settings saved')->success()->send();
    }
}
