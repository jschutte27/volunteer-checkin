<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Outgoing email (SMTP). Values saved on Settings -> Email override the
 * MAIL_* environment variables; with no SMTP host anywhere, mail is only
 * written to the log.
 */
class MailSettings
{
    public const SECURITY = [
        'starttls' => 'STARTTLS (usually port 587)',
        'ssl' => 'SSL/TLS (usually port 465)',
        'none' => 'None (not recommended)',
    ];

    public function __construct(private Settings $settings) {}

    /** Saved in the database (not env). */
    public function hasStoredSmtp(): bool
    {
        return filled($this->settings->get('mail_host'));
    }

    /** @return array{host:?string,port:int,security:string,username:?string,from_address:?string,from_name:?string,has_password:bool} */
    public function stored(): array
    {
        $s = $this->settings;

        return [
            'host' => $s->get('mail_host'),
            'port' => (int) ($s->get('mail_port') ?: 587),
            'security' => $s->get('mail_security') ?: 'starttls',
            'username' => $s->get('mail_username'),
            'from_address' => $s->get('mail_from_address'),
            'from_name' => $s->get('mail_from_name'),
            'has_password' => filled($s->get('mail_password')),
        ];
    }

    /** @param array{host:string,port:int|string,security:string,username:?string,password:?string,from_address:string,from_name:?string} $data  password null = keep */
    public function store(array $data): void
    {
        $s = $this->settings;
        $s->set('mail_host', trim($data['host']));
        $s->set('mail_port', (string) (int) $data['port']);
        $s->set('mail_security', array_key_exists($data['security'], self::SECURITY) ? $data['security'] : 'starttls');
        $s->set('mail_username', filled($data['username'] ?? null) ? trim($data['username']) : null);
        $s->set('mail_from_address', trim($data['from_address']));
        $s->set('mail_from_name', filled($data['from_name'] ?? null) ? trim($data['from_name']) : null);

        if (($data['password'] ?? null) !== null) {
            $s->set('mail_password', $data['password'] === '' ? null : Crypt::encryptString($data['password']));
        }
    }

    /** Forget the saved SMTP settings and go back to the environment's. */
    public function clear(): void
    {
        foreach (['host', 'port', 'security', 'username', 'password', 'from_address', 'from_name'] as $key) {
            $this->settings->set("mail_{$key}", null);
        }
    }

    /** Push saved settings into the mail config. Called before the mailer is built. */
    public function apply(): void
    {
        if (! $this->hasStoredSmtp()) {
            return;
        }

        $stored = $this->stored();
        $password = null;
        if ($encrypted = $this->settings->get('mail_password')) {
            try {
                $password = Crypt::decryptString($encrypted);
            } catch (DecryptException) {
                // APP_KEY changed: the password must be entered again.
            }
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.scheme' => $stored['security'] === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.auto_tls' => $stored['security'] !== 'none',
            'mail.mailers.smtp.host' => $stored['host'],
            'mail.mailers.smtp.port' => $stored['port'],
            'mail.mailers.smtp.username' => $stored['username'],
            'mail.mailers.smtp.password' => $password,
            'mail.mailers.smtp.timeout' => 15,
        ]);

        if (filled($stored['from_address'])) {
            config(['mail.from.address' => $stored['from_address']]);
        }
        if (filled($stored['from_name'])) {
            config(['mail.from.name' => $stored['from_name']]);
        }
    }

    /** False when mail only goes to the log (nothing would arrive). */
    public function canSend(): bool
    {
        // SMTP saved on Settings -> Email counts even before apply() has run
        // (it is only applied when the mailer is first used).
        return $this->hasStoredSmtp()
            || ! in_array(config('mail.default'), ['log', null], true);
    }

    /** What is actually in use, for display (never the password). */
    public function summary(): array
    {
        $mailer = config('mail.default');

        return [
            'source' => $this->hasStoredSmtp() ? 'Saved on this page' : 'Environment (MAIL_* variables)',
            'mailer' => $mailer,
            'host' => $mailer === 'smtp' ? config('mail.mailers.smtp.host').':'.config('mail.mailers.smtp.port') : null,
            'from' => trim(config('mail.from.name').' <'.config('mail.from.address').'>'),
            'working' => $this->canSend(),
        ];
    }
}
