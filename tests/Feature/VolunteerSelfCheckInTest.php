<?php

namespace Tests\Feature;

use App\Livewire\VolunteerScreen;
use App\Models\Ministry;
use App\Models\ScreeningQuestion;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Support\CheckInSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;
use Tests\TestCase;

class VolunteerSelfCheckInTest extends TestCase
{
    use RefreshDatabase;

    private function fakeGoogle(string $email, bool $verified = true): void
    {
        $user = (new SocialiteUser)->setRaw(['email_verified' => $verified])->map([
            'id' => 'g-'.md5($email), 'name' => 'Someone', 'email' => $email,
        ]);
        Socialite::shouldReceive('driver->user')->andReturn($user);
    }

    private function signInAs(string $email): void
    {
        app(\App\Support\VolunteerSession::class)->login($email);
    }

    public function test_guests_are_sent_to_the_sign_in_page(): void
    {
        $this->get('/me')->assertRedirect('/me/sign-in');
        $this->get('/me/sign-in')->assertOk()->assertSee('Sign in with Google');
    }

    public function test_root_sends_phones_to_self_check_in(): void
    {
        $this->get('/')->assertRedirect('/me');
    }

    public function test_volunteer_signs_in_with_matching_google_email(): void
    {
        $jane = Volunteer::factory()->remoteLogin()->create(['first_name' => 'Jane', 'email' => 'Jane.Doe@Example.org']);
        $this->assertSame('jane.doe@example.org', $jane->email);

        $this->get('/auth/google/volunteer');
        $this->fakeGoogle('jane.doe@example.org');

        $this->get('/auth/google/callback')->assertRedirect('/me');
        $this->get('/me')->assertOk()->assertSee(['Hi Jane!', 'not checked in.', 'Check in']);

        // A volunteer sign-in is not an admin login.
        $this->assertGuest();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_unknown_or_inactive_email_is_rejected(): void
    {
        Volunteer::factory()->remoteLogin()->inactive()->create(['email' => 'old@example.org']);

        foreach (['nobody@example.org', 'old@example.org'] as $email) {
            $this->get('/auth/google/volunteer');
            $this->fakeGoogle($email);
            $this->get('/auth/google/callback')
                ->assertRedirect('/me/sign-in')
                ->assertSessionHas('volunteer_error');
            $this->get('/me')->assertRedirect('/me/sign-in');
        }
    }

    public function test_unverified_google_email_is_rejected(): void
    {
        Volunteer::factory()->remoteLogin()->create(['email' => 'jane@example.org']);

        $this->get('/auth/google/volunteer');
        $this->fakeGoogle('jane@example.org', verified: false);

        $this->get('/auth/google/callback')->assertRedirect('/me/sign-in');
        $this->get('/me')->assertRedirect('/me/sign-in');
    }

    public function test_admin_sign_in_still_requires_the_admin_list(): void
    {
        Volunteer::factory()->remoteLogin()->create(['email' => 'jane@example.org']);

        $this->get('/auth/google');
        $this->fakeGoogle('jane@example.org');

        $this->get('/auth/google/callback')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_check_in_and_out_from_the_phone(): void
    {
        $jane = Volunteer::factory()->remoteLogin()->create(['first_name' => 'Jane', 'email' => 'jane@example.org']);
        $pantry = Ministry::factory()->create(['name' => 'Food Pantry']);
        $q = ScreeningQuestion::factory()->create(['expected_answer' => true]);
        $this->signInAs('jane@example.org');

        Livewire::test(VolunteerScreen::class)
            ->assertSet('step', 'home')
            ->assertSee('None yet.')
            ->call('startCheckIn')
            ->assertSet('step', 'ministry')
            ->call('back')->assertSet('step', 'home') // Back returns to their home screen
            ->call('startCheckIn')
            ->call('chooseMinistry', $pantry->id)
            ->call('answer', $q->id, true)
            ->call('complete')
            ->assertSee('Welcome, Jane!')
            ->call('startOver')
            ->assertSet('step', 'home')
            ->assertSee(['checked in to Food Pantry', 'Check out', 'Your recent check-ins'])
            ->call('startCheckIn')->assertSet('step', 'home') // already here: no second check-in
            ->call('checkOut')
            ->assertSee('Checked out')
            ->call('startOver')
            ->assertSee('not checked in.')
            ->assertSeeInOrder(['Your recent check-ins', 'Food Pantry'])
            ->assertDontSee('Change'); // fixing check-ins is off by default

        $visit = Visit::sole();
        $this->assertSame($jane->id, $visit->volunteer_id);
        $this->assertSame(Visit::CHECKIN_SELF, $visit->check_in_method);
        $this->assertSame(Visit::CHECKOUT_SELF, $visit->checkout_method);
        $this->assertNull($visit->kiosk_id);
    }

    public function test_shared_family_email_picks_who_is_checking_in(): void
    {
        $mom = Volunteer::factory()->remoteLogin()->create(['first_name' => 'Mary', 'email' => 'family@example.org']);
        $kid = Volunteer::factory()->remoteLogin()->create(['first_name' => 'Tim', 'email' => 'family@example.org']);
        $other = Volunteer::factory()->remoteLogin()->create(['first_name' => 'Zed', 'email' => 'zed@example.org']);
        $this->signInAs('family@example.org');

        Livewire::test(VolunteerScreen::class)
            ->assertSet('step', 'start')
            ->assertSee('Who is checking in?')
            ->assertSee('Mary')->assertSee('Tim')->assertDontSee('Zed')
            ->call('selectVolunteer', $other->id) // not theirs: ignored
            ->assertSet('volunteerId', null)
            ->call('selectVolunteer', $kid->id)
            ->assertSet('volunteerId', $kid->id)
            ->assertSet('step', 'home')
            ->assertSee('Not Tim?')
            ->call('switchPerson')
            ->assertSet('step', 'start');
    }

    public function test_deactivated_volunteer_loses_access_immediately(): void
    {
        $jane = Volunteer::factory()->remoteLogin()->create(['email' => 'jane@example.org']);
        $this->signInAs('jane@example.org');
        $component = Livewire::test(VolunteerScreen::class)->assertSet('volunteerId', $jane->id);

        $jane->update(['active' => false]);

        $component->call('checkOut')->assertUnauthorized();
        $this->get('/me')->assertRedirect('/me/sign-in');
    }

    public function test_remote_sign_in_can_be_turned_off_per_volunteer(): void
    {
        // Off unless an admin turns it on.
        $this->assertFalse(Volunteer::factory()->create()->fresh()->remote_login);

        $jane = Volunteer::factory()->remoteLogin()->create(['email' => 'jane@example.org']);

        $this->signInAs('jane@example.org');
        $component = Livewire::test(VolunteerScreen::class)->assertSet('volunteerId', $jane->id);

        // Switching it off ends existing sessions and blocks new Google sign-ins.
        $jane->update(['remote_login' => false]);
        $component->call('checkOut')->assertUnauthorized();
        $this->get('/me')->assertRedirect('/me/sign-in');

        $this->get('/auth/google/volunteer');
        $this->fakeGoogle('jane@example.org');
        $this->get('/auth/google/callback')->assertRedirect('/me/sign-in')->assertSessionHas('volunteer_error');

    }

    public function test_remember_cookie_restores_the_sign_in(): void
    {
        Volunteer::factory()->remoteLogin()->create(['first_name' => 'Jane', 'email' => 'jane@example.org']);

        $this->signInAs('jane@example.org');
        $token = \Illuminate\Support\Facades\Cookie::queued('volunteer_remember')->getValue();
        session()->flush();

        $this->withCookie('volunteer_remember', $token)->get('/me')->assertOk()->assertSee('Jane');

        // The old cookie format (just an email) and made-up tokens don't work.
        session()->flush();
        $this->withCookie('volunteer_remember', json_encode(['email' => 'jane@example.org', 'until' => now()->addDay()->timestamp]))
            ->get('/me')->assertRedirect('/me/sign-in');

        // Expired.
        session()->flush();
        $this->travel(61)->days();
        $this->withCookie('volunteer_remember', $token)->get('/me')->assertRedirect('/me/sign-in');
    }

    public function test_admin_can_sign_out_a_volunteers_phones(): void
    {
        $jane = Volunteer::factory()->remoteLogin()->create(['first_name' => 'Jane', 'email' => 'jane@example.org']);
        $this->signInAs('jane@example.org');
        $token = \Illuminate\Support\Facades\Cookie::queued('volunteer_remember')->getValue();
        $this->get('/me')->assertOk();
        $volunteerSession = session()->all();

        $this->actingAs(\App\Models\User::factory()->create(['email' => 'admin@example.org']));
        \Livewire\Livewire::test(\App\Filament\Resources\Volunteers\Pages\ViewVolunteer::class, ['record' => $jane->getRouteKey()])
            ->assertActionVisible('signOutPhones')
            ->callAction('signOutPhones')
            ->assertNotified();
        $this->assertDatabaseCount('volunteer_devices', 0);

        // Both the open session and the remembered cookie stop working.
        auth()->logout();
        $this->withSession($volunteerSession)->get('/me')->assertRedirect('/me/sign-in');
        session()->flush();
        $this->withCookie('volunteer_remember', $token)->get('/me')->assertRedirect('/me/sign-in');
    }

    public function test_sign_out(): void
    {
        Volunteer::factory()->remoteLogin()->create(['email' => 'jane@example.org']);
        $this->signInAs('jane@example.org');

        $token = \Illuminate\Support\Facades\Cookie::queued('volunteer_remember')->getValue();

        $this->post('/me/sign-out')->assertRedirect('/me/sign-in');
        $this->get('/me')->assertRedirect('/me/sign-in');
        $this->assertDatabaseCount('volunteer_devices', 0);
        $this->withCookie('volunteer_remember', $token)->get('/me')->assertRedirect('/me/sign-in');
    }

    public function test_can_be_turned_off(): void
    {
        Volunteer::factory()->remoteLogin()->create(['email' => 'jane@example.org']);
        $this->signInAs('jane@example.org');
        app(CheckInSettings::class)->setEnabled('self_check_in_enabled', false);

        $this->get('/me')->assertForbidden()->assertSee('Volunteer sign-in is turned off');
    }
}
