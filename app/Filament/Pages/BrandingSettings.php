<?php

namespace App\Filament\Pages;

use App\Support\Branding;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use UnitEnum;

class BrandingSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Branding';

    protected static ?string $title = 'Branding';

    protected static ?string $slug = 'settings/branding';

    protected string $view = 'filament.pages.settings-form';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(Branding $branding): void
    {
        $this->form->fill([
            'title' => $branding->title(),
            'tagline' => $branding->tagline(),
            'color' => $branding->color(),
            'logo' => null,
            'remove_logo' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $branding = app(Branding::class);

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Logo')->columnSpanFull()
                    ->description('Shown at the top of the kiosk and the admin panel. PNG, JPG, WebP or GIF, up to 1 MB. A wide logo with a transparent or white background works best.')
                    ->schema([
                        Text::make(fn () => $branding->hasLogo()
                            ? new HtmlString('<img src="'.e($branding->logoUrl()).'" alt="Current logo" style="max-height:80px;background:#fff;padding:8px;border-radius:8px">')
                            : 'No logo uploaded yet.'),
                        FileUpload::make('logo')
                            ->label($branding->hasLogo() ? 'Replace logo' : 'Upload logo')
                            ->image()
                            ->acceptedFileTypes(Branding::LOGO_MIME_TYPES)
                            ->maxSize(Branding::LOGO_MAX_KB)
                            ->disk('local')
                            ->directory('branding-uploads')
                            ->visibility('private'),
                        Toggle::make('remove_logo')
                            ->label('Remove the current logo')
                            ->visible($branding->hasLogo()),
                    ]),
                Section::make('Text')->columnSpanFull()
                    ->schema([
                        TextInput::make('title')->required()->maxLength(80),
                        TextInput::make('tagline')->maxLength(120)->helperText('Leave empty to hide it.'),
                    ]),
                Section::make('Colour')->columnSpanFull()
                    ->description('Used for the kiosk header and buttons, and for buttons and links in the admin panel. Text on top of it switches between white and dark automatically.')
                    ->schema([
                        ColorPicker::make('color')
                            ->label('Theme colour')
                            ->hex()
                            ->regex(Branding::COLOR_PATTERN)
                            ->placeholder(Branding::DEFAULT_COLOR)
                            ->helperText('Leave empty for the default ('.Branding::DEFAULT_COLOR.').'),
                    ]),
            ]);
    }

    public function save(Branding $branding): void
    {
        $data = $this->form->getState();

        $branding->update($data['title'], filled($data['tagline'] ?? null) ? $data['tagline'] : null);
        $branding->setColor(filled($data['color'] ?? null) ? $data['color'] : null);

        if (! empty($data['logo'])) {
            $disk = Storage::disk('local');
            $bytes = $disk->get($data['logo']);
            $disk->delete($data['logo']);

            if (! $bytes || ! $branding->storeLogo($bytes)) {
                Notification::make()->title('That file is not a supported image.')->danger()->send();

                return;
            }
        } elseif (! empty($data['remove_logo'])) {
            $branding->removeLogo();
        }

        Notification::make()->title('Branding saved')->success()->send();

        // Reload so the panel header picks up the new logo.
        $this->redirect(static::getUrl());
    }
}
