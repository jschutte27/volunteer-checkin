<?php

namespace Tests\Feature;

use App\Filament\Resources\Volunteers\Pages\ListVolunteers;
use App\Filament\Resources\Volunteers\VolunteerResource;
use App\Livewire\KioskScreen;
use App\Livewire\VolunteerScreen;
use App\Models\Kiosk;
use App\Models\Ministry;
use App\Models\User;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Services\CheckInService;
use App\Support\CheckInSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class KioskSignupTest extends TestCase
{
    use RefreshDatabase;

    private Ministry $pantry;

    protected function setUp(): void
    {
        parent::setUp();
        Kiosk::factory()->withToken('kiosk-token')->create();
        $this->pantry = Ministry::factory()->create(['name' => 'Food Pantry']);
    }

    private function kiosk()
    {
        return Livewire::withCookie(config('checkin.kiosk.cookie'), 'kiosk-token')->test(KioskScreen::class);
    }

    private function signUp(array $fields = [])
    {
        $fields += ['firstName' => 'Nina', 'lastName' => 'New', 'email' => '', 'phone' => ''];
        $kiosk = $this->kiosk()->call('startSignup')->assertSet('step', 'signup');
        foreach ($fields as $k => $v) {
            $kiosk->set($k, $v);
        }

        return $kiosk->call('submitSignup');
    }

    public function test_sign_up_gets_the_next_badge_number(): void
    {
        $this->signUp();

        $this->assertSame((string) config('checkin.badges.start'), Volunteer::sole()->badge_code);
    }

    public function test_sign_up_button_follows_the_setting(): void
    {
        $this->kiosk()->assertSee('New here? Sign up');

        app(CheckInSettings::class)->setEnabled('kiosk_signup_enabled', false);
        $this->kiosk()->assertDontSee('New here? Sign up')
            ->call('startSignup')->assertSet('step', 'start');
    }

    public function test_sign_up_validates_input(): void
    {
        $this->signUp(['firstName' => '', 'email' => 'not-an-email'])
            ->assertHasErrors(['firstName' => 'required', 'email' => 'email'])
            ->assertSet('step', 'signup');

        $this->assertDatabaseCount('volunteers', 0);
    }

    public function test_new_volunteer_can_check_in_once_before_approval(): void
    {
        $this->signUp(['email' => 'Nina@Example.org', 'phone' => '555-0100'])
            ->assertHasNoErrors()
            ->assertSet('step', 'ministry')
            ->call('chooseMinistry', $this->pantry->id)
            ->assertSet('step', 'done')
            ->assertSee('confirm your registration');

        $nina = Volunteer::sole();
        $this->assertSame('nina@example.org', $nina->email);
        $this->assertNotNull($nina->signed_up_at);
        $this->assertTrue($nina->isPendingApproval());
        $this->assertTrue(Visit::sole()->isOpen());

        // Checking out is always allowed.
        $this->kiosk()->set('search', $nina->first_name)->call('selectVolunteer', $nina->id)->assertSet('step', 'checkout')->call('checkOut');

        // Next visit: blocked until approved.
        $this->kiosk()->set('search', $nina->first_name)->call('selectVolunteer', $nina->id)
            ->assertSet('step', 'pending')
            ->assertSee('waiting for a staff member to approve');

        $this->expectException(InvalidArgumentException::class);
        app(CheckInService::class)->checkIn($nina->fresh(), $this->pantry);
    }

    public function test_approved_volunteer_checks_in_normally(): void
    {
        $this->signUp()->call('chooseMinistry', $this->pantry->id);
        $nina = Volunteer::sole();
        Visit::query()->update(['checked_out_at' => now()]);

        $nina->approve(User::factory()->create());

        $this->kiosk()->set('search', $nina->first_name)->call('selectVolunteer', $nina->id)->assertSet('step', 'ministry');
    }

    public function test_no_approval_needed_when_turned_off(): void
    {
        app(CheckInSettings::class)->setEnabled('signup_requires_approval', false);

        $this->signUp()->call('chooseMinistry', $this->pantry->id)->assertDontSee('confirm your registration');

        $this->assertFalse(Volunteer::sole()->isPendingApproval());
    }

    public function test_pending_volunteers_are_unblocked_if_approval_is_turned_off_later(): void
    {
        $this->signUp()->call('chooseMinistry', $this->pantry->id);
        Visit::query()->update(['checked_out_at' => now()]);
        app(CheckInSettings::class)->setEnabled('signup_requires_approval', false);

        $this->kiosk()->set('search', 'Nina')->call('selectVolunteer', Volunteer::sole()->id)->assertSet('step', 'ministry');
    }

    public function test_existing_email_reuses_the_record(): void
    {
        $jane = Volunteer::factory()->create(['first_name' => 'Jane', 'email' => 'jane@example.org']);

        $this->signUp(['firstName' => 'Janie', 'lastName' => 'X', 'email' => 'JANE@example.org'])
            ->assertSet('volunteerId', $jane->id);

        $this->assertDatabaseCount('volunteers', 1);
    }

    public function test_email_of_a_deactivated_volunteer_is_refused(): void
    {
        Volunteer::factory()->inactive()->create(['email' => 'gone@example.org']);

        $this->signUp(['email' => 'gone@example.org'])->assertHasErrors('email');

        $this->assertDatabaseCount('volunteers', 1);
    }

    public function test_volunteers_added_by_staff_are_approved(): void
    {
        $this->assertFalse(Volunteer::factory()->create()->isPendingApproval());
    }

    public function test_phone_check_in_also_respects_approval(): void
    {
        $this->signUp(['email' => 'nina@example.org'])->call('chooseMinistry', $this->pantry->id);
        Visit::query()->update(['checked_out_at' => now()]);
        // Remote sign-in starts off for kiosk sign-ups; an admin turned it on.
        Volunteer::sole()->update(['remote_login' => true]);
        app(\App\Support\VolunteerSession::class)->login('nina@example.org');

        Livewire::test(VolunteerScreen::class)->assertSet('step', 'pending');
    }

    public function test_admin_sees_and_approves_pending_sign_ups(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.org']);
        $this->signUp()->call('chooseMinistry', $this->pantry->id);
        $nina = Volunteer::sole();
        $staffAdded = Volunteer::factory()->create();

        $this->actingAs($admin);
        $this->assertSame(1, VolunteerResource::pendingCount());

        // The menu shows "Waiting for approval 1", linking to the filtered list.
        $pendingUrl = VolunteerResource::getUrl('index', ['tab' => 'pending']);
        $this->get('/admin')->assertOk()
            ->assertSee('Waiting for approval')
            ->assertSee(e($pendingUrl), false);

        Livewire::withQueryParams(['tab' => 'pending'])->test(ListVolunteers::class)
            ->assertSet('activeTab', 'pending')
            ->assertCanSeeTableRecords([$nina])
            ->assertCanNotSeeTableRecords([$staffAdded]);

        Livewire::test(ListVolunteers::class)
            ->filterTable('approval', true)
            ->assertCanSeeTableRecords([$nina])
            ->assertCanNotSeeTableRecords([$staffAdded])
            ->callTableAction('approve', $nina);

        $this->assertFalse($nina->fresh()->isPendingApproval());
        $this->assertSame($admin->id, $nina->fresh()->approved_by);
        $this->assertSame(0, VolunteerResource::pendingCount());
        $this->get('/admin')->assertOk()
            ->assertDontSee(e($pendingUrl), false);
        $this->get(VolunteerResource::getUrl('view', ['record' => $nina]))->assertOk()->assertSee($admin->email);
    }

    public function test_similar_name_asks_is_this_you_and_can_use_existing(): void
    {
        $existing = Volunteer::factory()->create(['first_name' => 'Nicole', 'last_name' => 'Newman']);
        Volunteer::factory()->create(['first_name' => 'Zed', 'last_name' => 'Other']);

        $this->signUp(['firstName' => 'Nina', 'lastName' => 'New'])
            ->assertSet('step', 'signup-match')
            ->assertSee('Is one of these you?')
            ->assertSee('Nicole Newman')
            ->assertDontSee('Zed Other')
            ->call('useExistingVolunteer', $existing->id)
            ->assertSet('step', 'ministry')
            ->assertSet('volunteerId', $existing->id);

        $this->assertDatabaseCount('volunteers', 2);
    }

    public function test_swapped_names_are_offered_and_new_can_still_be_created(): void
    {
        Volunteer::factory()->create(['first_name' => 'Newton', 'last_name' => 'Nina']);

        $this->signUp(['firstName' => 'Nina', 'lastName' => 'New'])
            ->assertSet('step', 'signup-match')
            ->assertSee('Newton Nina')
            ->call('confirmNewVolunteer')
            ->assertSet('step', 'ministry');

        $this->assertDatabaseHas('volunteers', ['first_name' => 'Nina', 'last_name' => 'New']);
    }

    public function test_cannot_pick_a_volunteer_that_was_not_offered(): void
    {
        Volunteer::factory()->create(['first_name' => 'Nicole', 'last_name' => 'Newman']);
        $other = Volunteer::factory()->create(['first_name' => 'Zed', 'last_name' => 'Other']);

        $this->signUp()->assertSet('step', 'signup-match')
            ->call('useExistingVolunteer', $other->id)
            ->assertSet('step', 'signup-match');
    }

    public function test_inactive_volunteers_are_not_offered(): void
    {
        Volunteer::factory()->create(['first_name' => 'Nicole', 'last_name' => 'Newman', 'active' => false]);

        $this->signUp()->assertSet('step', 'ministry');
    }

    public function test_no_match_hint_has_no_stray_blade_directives(): void
    {
        $this->kiosk()->set('search', 'Zzzz')
            ->assertSeeText('Please check the spelling, or sign up below if this is your first time.')
            ->assertDontSee('@if', false)->assertDontSee('@endif', false);

        app(CheckInSettings::class)->setEnabled('kiosk_signup_enabled', false);
        $this->kiosk()->set('search', 'Zzzz')
            ->assertSeeText('Please check the spelling.')
            ->assertDontSee('@endif', false);
    }
}
