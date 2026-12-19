<?php

namespace App\Filament\Pages;

use App\Support\MailSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Throwable;
use UnitEnum;

class EmailSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 12;

    protected static ?string $navigationLabel = 'Email';

    protected static ?string $title = 'Email settings';

    protected static ?string $slug = 'settings/email';

    protected string $view = 'filament.pages.settings-form';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(MailSettings $mail): void
    {
        $stored = $mail->stored();
        $this->form->fill([
            'host' => $stored['host'],
            'port' => $stored['port'],
            'security' => $stored['security'],
            'username' => $stored['username'],
            'password' => null,
            'from_address' => $stored['from_address'] ?: config('mail.from.address'),
            'from_name' => $stored['from_name'] ?: config('mail.from.name'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $mail = app(MailSettings::class);
        $mail->apply();
        $summary = $mail->summary();
        $stored = $mail->stored();

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Currently in use')->columnSpanFull()
                    ->schema([
                        Text::make($summary['working']
                            ? "Sending with {$summary['mailer']}".($summary['host'] ? " via {$summary['host']}" : '')." from {$summary['from']}. Source: {$summary['source']}."
                            : 'Email is not set up: messages are only written to the log. Fill in the SMTP server below (or set the MAIL_* environment variables).'),
                    ]),
                Section::make('SMTP server')->columnSpanFull()->columns(2)
                    ->description('Saved here, these override the MAIL_* environment variables. Leave the host empty to use the environment.')
                    ->schema([
                        TextInput::make('host')->label('SMTP host')->placeholder('smtp.example.org')->maxLength(255),
                        TextInput::make('port')->integer()->minValue(1)->maxValue(65535)->default(587)->requiredWith('host'),
                        Select::make('security')->options(MailSettings::SECURITY)->default('starttls')->selectablePlaceholder(false),
                        TextInput::make('username')->maxLength(255)->autocomplete('off'),
                        TextInput::make('password')->password()->revealable()->autocomplete('new-password')->maxLength(255)
                            ->placeholder($stored['has_password'] ? '•••••••• (saved, leave blank to keep)' : null)
                            ->helperText('Stored encrypted.'),
                        Text::make(''),
                        TextInput::make('from_address')->label('From address')->email()->maxLength(255)->requiredWith('host'),
                        TextInput::make('from_name')->label('From name')->maxLength(100),
                    ]),
            ]);
    }

    public function save(MailSettings $mail): void
    {
        $data = $this->form->getState();

        if (blank($data['host'] ?? null)) {
            $mail->clear();
            Notification::make()->title('Using the environment email settings')->success()->send();

            return;
        }

        $mail->store([
            'host' => $data['host'],
            'port' => $data['port'] ?: 587,
            'security' => $data['security'] ?: 'starttls',
            'username' => $data['username'] ?? null,
            'password' => filled($data['password'] ?? null) ? $data['password'] : null,
            'from_address' => $data['from_address'],
            'from_name' => $data['from_name'] ?? null,
        ]);

        $this->data['password'] = null;
        Notification::make()->title('Email settings saved')->body('Use "Send test email" to check them.')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendTest')
                ->label('Send test email')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->modalDescription(fn () => 'Send a test message to '.Auth::user()->email.' using the saved settings.')
                ->action(function (MailSettings $mail) {
                    $to = Auth::user()->email;
                    try {
                        $mail->apply();
                        Mail::purge();
                        Mail::raw('This is a test message from Volunteer Check-In. Email is working.', function ($message) use ($to) {
                            $message->to($to)->subject('Volunteer Check-In test email');
                        });
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->title('Sending failed')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    $summary = $mail->summary();
                    $summary['working']
                        ? Notification::make()->title("Test email sent to {$to}")->success()->send()
                        : Notification::make()->title('Written to the log only')->body('No SMTP server is set up, so nothing was sent.')->warning()->send();
                }),
        ];
    }
}
