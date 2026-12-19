<?php

namespace Tests\Feature;

use App\Models\Kiosk;
use App\Models\KioskPairing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KioskPairingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['email' => 'admin@example.org']);
    }

    public function test_unpaired_device_is_sent_to_pairing_screen(): void
    {
        $this->get('/kiosk')->assertRedirect('/kiosk/pair');
    }

    public function test_pairing_screen_shows_qr_code_and_code(): void
    {
        $response = $this->get('/kiosk/pair')->assertOk();

        $pairing = KioskPairing::sole();
        $response->assertSee($pairing->code)->assertSee('<svg', false);
        $response->assertSee(route('kiosk-pairings.approve', $pairing));
        $this->getJson('/kiosk/pair/status')->assertJson(['state' => 'pending']);
    }

    public function test_full_pairing_flow(): void
    {
        $this->get('/kiosk/pair');
        $pairing = KioskPairing::sole();

        // The admin opens the QR link on their phone.
        $this->actingAs($this->admin())
            ->get("/kiosk-pairings/{$pairing->id}")
            ->assertOk()
            ->assertSee('Approve a kiosk');

        $this->post("/kiosk-pairings/{$pairing->id}", ['code' => 'WRONG1', 'name' => 'Lobby'])
            ->assertSessionHasErrors('code');

        $this->post("/kiosk-pairings/{$pairing->id}", ['code' => strtolower($pairing->code), 'name' => 'Lobby'])
            ->assertOk()
            ->assertSee('Kiosk approved');

        // The kiosk's next poll claims the device token.
        $response = $this->getJson('/kiosk/pair/status')->assertJson(['state' => 'paired']);
        $token = $response->getCookie(config('checkin.kiosk.cookie'), decrypt: false)?->getValue();
        $this->assertNotEmpty($token);

        $kiosk = Kiosk::sole();
        $this->assertSame('Lobby', $kiosk->name);
        $this->assertTrue($kiosk->isUsable());
        $this->assertNotNull($pairing->fresh()->claimed_at);
    }

    public function test_token_is_only_issued_to_the_session_that_requested_it(): void
    {
        $this->get('/kiosk/pair');
        $pairing = KioskPairing::sole();
        app(\App\Services\KioskPairingService::class)->approve($pairing, $this->admin(), 'Lobby');

        // A different browser (no pairing secret in its session) gets nothing.
        $this->assertNull(app(\App\Services\KioskPairingService::class)->claim($pairing, 'not-the-secret'));
        $this->assertNull(Kiosk::sole()->token_hash);
    }

    public function test_expired_pairing_cannot_be_approved(): void
    {
        $this->get('/kiosk/pair');
        $pairing = KioskPairing::sole();
        $pairing->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($this->admin())
            ->post("/kiosk-pairings/{$pairing->id}", ['code' => $pairing->code, 'name' => 'Lobby'])
            ->assertStatus(410);
    }

    public function test_approval_page_requires_admin(): void
    {
        $this->get('/kiosk/pair');
        $pairing = KioskPairing::sole();

        $this->get("/kiosk-pairings/{$pairing->id}")->assertRedirect('/admin/login');

        $this->actingAs(User::factory()->create(['email' => 'nobody@example.org']))
            ->get("/kiosk-pairings/{$pairing->id}")
            ->assertForbidden();
    }

    public function test_paired_kiosk_can_open_check_in_screen(): void
    {
        Kiosk::factory()->withToken('secret-token')->create();

        $this->withCookie(config('checkin.kiosk.cookie'), 'secret-token')
            ->get('/kiosk')
            ->assertOk()
            ->assertSee('Scan your badge or type your name');
    }

    public function test_revoked_or_expired_kiosk_is_rejected(): void
    {
        $kiosk = Kiosk::factory()->withToken('secret-token')->create();
        $kiosk->revoke();

        $this->withCookie(config('checkin.kiosk.cookie'), 'secret-token')
            ->get('/kiosk')->assertRedirect('/kiosk/pair');

        Kiosk::factory()->withToken('old-token')->create(['expires_at' => now()->subDay()]);
        $this->withCookie(config('checkin.kiosk.cookie'), 'old-token')
            ->get('/kiosk')->assertRedirect('/kiosk/pair');
    }

    public function test_kiosk_cookie_does_not_grant_admin_access(): void
    {
        Kiosk::factory()->withToken('secret-token')->create();

        $this->withCookie(config('checkin.kiosk.cookie'), 'secret-token')
            ->get('/admin')->assertRedirect('/admin/login');
    }
}
