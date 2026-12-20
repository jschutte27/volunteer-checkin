<?php

namespace Tests\Feature;

use App\Livewire\KioskScreen;
use App\Models\Kiosk;
use App\Models\Ministry;
use App\Models\ScreeningQuestion;
use App\Models\Visit;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KioskScreenTest extends TestCase
{
    use RefreshDatabase;

    private function kiosk()
    {
        Kiosk::factory()->withToken('kiosk-token')->create();

        return Livewire::withCookie(config('checkin.kiosk.cookie'), 'kiosk-token')->test(KioskScreen::class);
    }

    public function test_requires_a_paired_kiosk(): void
    {
        Livewire::test(KioskScreen::class)->assertUnauthorized();
    }

    public function test_name_search_and_full_check_in(): void
    {
        $jane = Volunteer::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe']);
        Volunteer::factory()->create(['first_name' => 'Janet', 'last_name' => 'Roe']);
        Volunteer::factory()->inactive()->create(['first_name' => 'Jane', 'last_name' => 'Hidden']);
        $pantry = Ministry::factory()->create(['name' => 'Food Pantry']);
        $q = ScreeningQuestion::factory()->create(['question' => 'Feeling well?', 'expected_answer' => true]);

        $this->kiosk()
            ->set('search', 'jan')
            ->assertSee('Jane Doe')->assertSee('Janet Roe')->assertDontSee('Hidden')
            ->set('search', 'jane d')
            ->call('submitSearch')
            ->assertSet('step', 'ministry')
            ->assertSee('Food Pantry')
            ->call('chooseMinistry', $pantry->id)
            ->assertSet('step', 'questions')
            ->assertSee('Feeling well?')
            ->assertDontSee('Check in</button>', false)
            ->call('answer', $q->id, true)
            ->call('complete')
            ->assertSet('step', 'done')
            ->assertDispatched('kiosk-feedback')
            ->assertSee('Welcome, Jane!');

        $visit = Visit::sole();
        $this->assertSame($jane->id, $visit->volunteer_id);
        $this->assertTrue($visit->isOpen());
        $this->assertNotNull($visit->kiosk_id);
    }

    public function test_badge_scan_selects_volunteer_and_checks_out_when_already_here(): void
    {
        $vol = Volunteer::factory()->create(['first_name' => 'Sam', 'badge_code' => 'V123']);
        $visit = Visit::create(['volunteer_id' => $vol->id, 'ministry_id' => Ministry::factory()->create()->id, 'checked_in_at' => now()->subHour()]);

        $this->kiosk()
            ->set('search', 'V123')
            ->call('submitSearch')
            ->assertSet('step', 'checkout')
            ->assertSee('Hi Sam!')
            ->call('checkOut')
            ->assertSet('step', 'done')
            ->assertSee('Checked out');

        $this->assertFalse($visit->fresh()->isOpen());
    }

    public function test_no_questions_checks_in_straight_after_ministry(): void
    {
        $vol = Volunteer::factory()->create();
        $m = Ministry::factory()->create();

        $this->kiosk()
            ->set('search', $vol->first_name)->call('selectVolunteer', $vol->id)
            ->call('chooseMinistry', $m->id)
            ->assertSet('step', 'done');

        $this->assertTrue(Visit::sole()->isOpen());
    }

    public function test_failed_screening_shows_warning(): void
    {
        $vol = Volunteer::factory()->create();
        $m = Ministry::factory()->create();
        $q = ScreeningQuestion::factory()->create(['expected_answer' => true]);

        $this->kiosk()
            ->set('search', $vol->first_name)->call('selectVolunteer', $vol->id)
            ->call('chooseMinistry', $m->id)
            ->call('answer', $q->id, false)
            ->call('complete')
            ->assertSet('outcome.tone', 'warning')
            ->assertSee('Not checked in');

        $this->assertFalse(Visit::sole()->isOpen());
    }

    public function test_locked_state_cannot_be_set_from_the_browser(): void
    {
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);

        $this->kiosk()->set('volunteerId', 1);
    }

    public function test_only_volunteers_listed_for_the_search_can_be_selected(): void
    {
        $shown = Volunteer::factory()->create(['first_name' => 'Alice', 'last_name' => 'Able']);
        $hidden = Volunteer::factory()->create(['first_name' => 'Zack', 'last_name' => 'Zed']);

        $this->kiosk()
            ->call('selectVolunteer', $hidden->id)          // nothing searched
            ->assertSet('step', 'start')->assertSet('volunteerId', null)
            ->set('search', 'Alice')
            ->call('selectVolunteer', $hidden->id)          // not in the results
            ->assertSet('step', 'start')->assertSet('volunteerId', null)
            ->call('selectVolunteer', $shown->id)
            ->assertSet('volunteerId', $shown->id);
    }
}
