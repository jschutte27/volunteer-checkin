<?php

namespace Tests\Feature;

use App\Filament\Resources\Admins\AdminResource;
use App\Filament\Resources\Admins\Pages\CreateAdmin;
use App\Filament\Resources\Admins\Pages\EditAdmin;
use App\Filament\Resources\Admins\Pages\ListAdmins;
use App\Livewire\KioskScreen;
use App\Models\Kiosk;
use App\Models\Ministry;
use App\Models\User;
use App\Notifications\VolunteerSignedUp;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Livewire;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // admin@example.org is in ADMIN_EMAILS (phpunit.xml).
        $this->owner = User::factory()->create(['email' => 'admin@example.org', 'is_admin' => true]);
        $this->actingAs($this->owner);
    }

    private function googleSignIn(string $email): void
    {
        auth()->logout();
        $google = (new SocialiteUser)->setRaw(['email_verified' => true])->map([
            'id' => 'g-'.md5($email), 'name' => 'Some One', 'email' => $email, 'avatar' => null,
        ]);
        Socialite::shouldReceive('driver->user')->andReturn($google);
    }

    public function test_admins_page_lists_owners(): void
    {
        $this->get(AdminResource::getUrl('index'))->assertOk()->assertSee('Admins');

        Livewire::test(ListAdmins::class)
            ->assertCanSeeTableRecords([$this->owner])
            ->assertSee('ADMIN_EMAILS');
    }

    public function test_admin_can_add_an_admin_who_can_then_sign_in(): void
    {
        Livewire::test(CreateAdmin::class)
            ->fillForm(['email' => 'New.Admin@Example.org', 'notify_signups' => false])
            ->call('create')
            ->assertHasNoFormErrors();

        $added = User::where('email', 'new.admin@example.org')->sole();
        $this->assertTrue($added->is_admin);
        $this->assertFalse($added->notify_signups);
        $this->assertSame($this->owner->id, $added->added_by);

        $this->googleSignIn('new.admin@example.org');
        $this->get('/auth/google/callback')->assertRedirect('/admin');
        $this->assertAuthenticatedAs($added->fresh());
        $this->assertSame(1, User::where('email', 'new.admin@example.org')->count());
    }

    public function test_removed_admin_loses_access(): void
    {
        $other = User::factory()->admin()->create(['email' => 'other@example.org']);

        Livewire::test(ListAdmins::class)
            ->callAction(TestAction::make('delete')->table($other));

        $this->assertFalse($other->fresh()->is_admin);
        $this->actingAs($other->fresh())->get('/admin')->assertForbidden();

        $this->googleSignIn('other@example.org');
        $this->get('/auth/google/callback')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_former_admin_can_be_added_again(): void
    {
        User::factory()->create(['email' => 'back@example.org', 'is_admin' => false]);

        Livewire::test(CreateAdmin::class)
            ->fillForm(['email' => 'back@example.org'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(User::where('email', 'back@example.org')->sole()->is_admin);
    }

    public function test_cannot_remove_yourself_or_an_owner(): void
    {
        Livewire::test(ListAdmins::class)
            ->assertActionHidden(TestAction::make('delete')->table($this->owner));

        $other = User::factory()->admin()->create();
        $this->actingAs($other);
        Livewire::test(EditAdmin::class, ['record' => $other->getRouteKey()])
            ->assertActionHidden(DeleteAction::class);
    }

    public function test_admin_can_change_notification_preference(): void
    {
        Livewire::test(EditAdmin::class, ['record' => $this->owner->getRouteKey()])
            ->fillForm(['notify_signups' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($this->owner->fresh()->notify_signups);
    }

    public function test_kiosk_sign_up_emails_opted_in_admins(): void
    {
        Notification::fake();
        $quiet = User::factory()->admin()->create(['notify_signups' => false]);
        $notAdmin = User::factory()->create(['notify_signups' => true]);
        Kiosk::factory()->withToken('kiosk-token')->create();
        Ministry::factory()->create();

        Livewire::withCookie(config('checkin.kiosk.cookie'), 'kiosk-token')->test(KioskScreen::class)
            ->call('startSignup')
            ->set('firstName', 'Nina')->set('lastName', 'New')
            ->call('submitSignup')
            ->assertSet('step', 'ministry');

        Notification::assertSentTo($this->owner, VolunteerSignedUp::class,
            fn (VolunteerSignedUp $n) => $n->volunteer->first_name === 'Nina'
                && str_contains($n->toMail($this->owner)->subject, 'Nina New'));
        Notification::assertNotSentTo([$quiet, $notAdmin], VolunteerSignedUp::class);
    }
}
