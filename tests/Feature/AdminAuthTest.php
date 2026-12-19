<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    private function fakeGoogleUser(string $email, bool $verified = true): void
    {
        $user = (new SocialiteUser)->setRaw(['email_verified' => $verified])->map([
            'id' => 'google-123',
            'name' => 'Test Admin',
            'email' => $email,
            'avatar' => 'https://example.org/a.png',
        ]);

        Socialite::shouldReceive('driver->user')->andReturn($user);
    }

    public function test_login_page_offers_google_sign_in_only(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Sign in with Google')
            ->assertDontSee('type="password"', false);
    }

    public function test_admin_pages_redirect_guests_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_allow_listed_google_account_can_sign_in(): void
    {
        $this->fakeGoogleUser('Admin@Example.org');

        $this->get('/auth/google/callback')->assertRedirect('/admin');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'admin@example.org', 'google_id' => 'google-123']);
        $this->get('/admin')->assertOk();
    }

    public function test_other_google_accounts_are_rejected(): void
    {
        $this->fakeGoogleUser('someone@example.org');

        $this->get('/auth/google/callback')
            ->assertRedirect('/admin/login')
            ->assertSessionHas('oauth_error');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_unverified_email_is_rejected(): void
    {
        $this->fakeGoogleUser('admin@example.org', verified: false);

        $this->get('/auth/google/callback')->assertRedirect('/admin/login');

        $this->assertGuest();
    }

    public function test_user_removed_from_allow_list_loses_access(): void
    {
        $user = User::factory()->create(['email' => 'former@example.org']);

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }
}
