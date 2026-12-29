<?php

namespace Tests\Feature;

use App\Filament\Pages\EmailSettingsPage;
use App\Mail\VolunteerSignInCode;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerLoginCode;
use App\Support\CheckInSettings;
use App\Support\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class EmailSignInTest extends TestCase
{
    use RefreshDatabase;

    private ?string $sentCode = null;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('x');
    }

    private function requestCode(string $email = 'vera@example.org')
    {
        $response = $this->post('/me/sign-in/email', ['email' => $email]);
        Mail::assertSent(VolunteerSignInCode::class, function (VolunteerSignInCode $mail) use ($email) {
            $this->sentCode = $mail->code;

            return $mail->hasTo(strtolower(trim($email)));
        });

        return $response;
    }

    public function test_sign_in_page_offers_email_codes(): void
    {
        $this->get('/me/sign-in')->assertOk()->assertSee('Sign in with email code');

        app(CheckInSettings::class)->setEnabled('email_code_sign_in_enabled', false);
        $this->get('/me/sign-in')->assertOk()->assertDontSee('Sign in with email code');
        $this->post('/me/sign-in/email', ['email' => 'a@example.org'])->assertNotFound();
    }

    public function test_email_codes_are_hidden_when_mail_only_goes_to_the_log(): void
    {
        config(['mail.default' => 'log']);

        $this->get('/me/sign-in')->assertOk()->assertDontSee('Sign in with email code');
    }

    public function test_volunteer_signs_in_with_emailed_code(): void
    {
        $vera = Volunteer::factory()->remoteLogin()->create(['email' => 'vera@example.org']);

        $this->requestCode('Vera@Example.org ')->assertRedirect('/me/sign-in/code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $this->sentCode);
        $this->assertNotSame($this->sentCode, VolunteerLoginCode::sole()->code_hash);

        $this->get('/me/sign-in/code')->assertOk()->assertSee('vera@example.org');
        $this->post('/me/sign-in/code', ['code' => substr($this->sentCode, 0, 3).' '.substr($this->sentCode, 3)])
            ->assertRedirect('/me');

        $this->get('/me')->assertOk()->assertSee($vera->first_name);
    }

    public function test_unknown_email_looks_the_same_but_sends_nothing(): void
    {
        $this->post('/me/sign-in/email', ['email' => 'nobody@example.org'])->assertRedirect('/me/sign-in/code');
        $this->get('/me/sign-in/code')->assertOk()->assertSee('nobody@example.org');

        Mail::assertNothingSent();
        $this->assertDatabaseCount('volunteer_login_codes', 0);
    }

    public function test_no_code_for_volunteers_without_remote_sign_in(): void
    {
        Volunteer::factory()->create(['email' => 'kiosk-only@example.org']);

        $this->post('/me/sign-in/email', ['email' => 'kiosk-only@example.org'])->assertRedirect('/me/sign-in/code');

        Mail::assertNothingSent();
        $this->assertDatabaseCount('volunteer_login_codes', 0);
    }

    public function test_wrong_code_is_rejected_and_code_locks_after_five_tries(): void
    {
        Volunteer::factory()->remoteLogin()->create(['email' => 'vera@example.org']);
        $this->requestCode();
        $wrong = str_pad((string) (((int) $this->sentCode + 1) % 1000000), 6, '0', STR_PAD_LEFT);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/me/sign-in/code', ['code' => $wrong])->assertSessionHasErrors('code');
        }

        // Even the right code no longer works.
        $this->post('/me/sign-in/code', ['code' => $this->sentCode])->assertSessionHasErrors('code');
        $this->get('/me')->assertRedirect('/me/sign-in');
    }

    public function test_code_works_once_and_expires(): void
    {
        Volunteer::factory()->remoteLogin()->create(['email' => 'vera@example.org']);
        $this->requestCode();
        $code = $this->sentCode;

        $this->post('/me/sign-in/code', ['code' => $code])->assertRedirect('/me');
        $this->post('/me/sign-out');

        $this->withSession(['volunteer_code_email' => 'vera@example.org'])
            ->post('/me/sign-in/code', ['code' => $code])->assertSessionHasErrors('code');

        $this->requestCode();
        $this->travel(11)->minutes();
        $this->post('/me/sign-in/code', ['code' => $this->sentCode])->assertSessionHasErrors('code');
    }

    public function test_only_the_newest_code_works(): void
    {
        Volunteer::factory()->remoteLogin()->create(['email' => 'vera@example.org']);
        $this->requestCode();
        $first = $this->sentCode;
        Mail::fake();
        $this->requestCode();

        if ($first !== $this->sentCode) {
            $this->post('/me/sign-in/code', ['code' => $first])->assertSessionHasErrors('code');
        }
        $this->post('/me/sign-in/code', ['code' => $this->sentCode])->assertRedirect('/me');
    }

    public function test_code_requests_are_rate_limited_per_email(): void
    {
        Volunteer::factory()->remoteLogin()->create(['email' => 'vera@example.org']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/me/sign-in/email', ['email' => 'vera@example.org'])->assertSessionHasNoErrors();
        }
        $this->post('/me/sign-in/email', ['email' => 'vera@example.org'])->assertSessionHasErrors('email');
        Mail::assertSentCount(5);
    }

    public function test_admin_can_save_smtp_settings_and_they_override_env(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'admin@example.org']));

        Livewire::test(EmailSettingsPage::class)
            ->fillForm([
                'host' => 'smtp.example.org', 'port' => 465, 'security' => 'ssl',
                'username' => 'mailer', 'password' => 's3cret', 'from_address' => 'checkin@example.org', 'from_name' => 'Check-In',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseMissing('settings', ['value' => 's3cret']);

        $mail = app(MailSettings::class);
        $mail->apply();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('s3cret', config('mail.mailers.smtp.password'));
        $this->assertSame('checkin@example.org', config('mail.from.address'));

        // Saving again with a blank password keeps the stored one.
        Livewire::test(EmailSettingsPage::class)->fillForm(['port' => 587, 'security' => 'starttls'])->call('save');
        app()->forgetScopedInstances();
        app(MailSettings::class)->apply();
        $this->assertSame('s3cret', config('mail.mailers.smtp.password'));
        $this->assertSame(587, config('mail.mailers.smtp.port'));

        // Clearing the host goes back to the environment.
        Livewire::test(EmailSettingsPage::class)->fillForm(['host' => ''])->call('save');
        app()->forgetScopedInstances();
        $this->assertFalse(app(MailSettings::class)->hasStoredSmtp());
    }

    public function test_send_test_email(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'admin@example.org']));

        Livewire::test(EmailSettingsPage::class)->assertOk()->callAction('sendTest')->assertNotified();
    }

    public function test_too_many_wrong_codes_in_a_day_pauses_code_sign_in_for_that_email(): void
    {
        Volunteer::factory()->remoteLogin()->create(['email' => 'vera@example.org']);

        // 3 codes x 5 wrong guesses = 15 failures.
        for ($round = 0; $round < 3; $round++) {
            $this->requestCode();
            $wrong = str_pad((string) (((int) $this->sentCode + 1) % 1000000), 6, '0', STR_PAD_LEFT);
            for ($i = 0; $i < 5; $i++) {
                $this->post('/me/sign-in/code', ['code' => $wrong]);
            }
        }

        // No more codes today, and even a correct code would be refused.
        $this->post('/me/sign-in/email', ['email' => 'vera@example.org'])->assertSessionHasErrors('email');
        $this->assertTrue(app(\App\Services\EmailCodeSignIn::class)->lockedOut('vera@example.org'));

        $this->travel(25)->hours();
        $this->assertFalse(app(\App\Services\EmailCodeSignIn::class)->lockedOut('vera@example.org'));
        Mail::fake();
        $this->requestCode();
        $this->post('/me/sign-in/code', ['code' => $this->sentCode])->assertRedirect('/me');
    }

    public function test_smtp_saved_in_the_admin_panel_enables_code_sign_in_when_env_mailer_is_log(): void
    {
        // As in Home Assistant: MAIL_MAILER=log, SMTP only saved on the Email page.
        config(['mail.default' => 'log']);
        $this->get('/me/sign-in')->assertDontSee('Sign in with email code');

        app(MailSettings::class)->store([
            'host' => 'smtp.example.org', 'port' => 587, 'security' => 'starttls',
            'username' => null, 'password' => null, 'from_address' => 'checkin@example.org', 'from_name' => null,
        ]);
        app()->forgetScopedInstances();
        config(['mail.default' => 'log']);

        $this->get('/me/sign-in')->assertOk()->assertSee('Sign in with email code');
    }
}
