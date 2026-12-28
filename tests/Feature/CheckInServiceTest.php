<?php

namespace Tests\Feature;

use App\Models\Ministry;
use App\Models\ScreeningQuestion;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Services\CheckInService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class CheckInServiceTest extends TestCase
{
    use RefreshDatabase;

    private CheckInService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CheckInService::class);
    }

    public function test_check_in_with_acceptable_answers(): void
    {
        $volunteer = Volunteer::factory()->create();
        $ministry = Ministry::factory()->create();
        $q = ScreeningQuestion::factory()->create(['expected_answer' => true]);

        $result = $this->service->checkIn($volunteer, $ministry, [$q->id => true]);

        $this->assertTrue($result->passed());
        $this->assertTrue($result->visit->isOpen());
        $this->assertSame($ministry->id, $volunteer->fresh()->last_ministry_id);
        $this->assertDatabaseHas('visit_answers', ['visit_id' => $result->visit->id, 'answer' => true, 'expected_answer' => true]);
    }

    public function test_unexpected_answer_records_visit_but_does_not_check_in(): void
    {
        $volunteer = Volunteer::factory()->create();
        $ministry = Ministry::factory()->create();
        $q = ScreeningQuestion::factory()->create(['expected_answer' => false, 'failure_message' => 'Please see staff.']);

        $result = $this->service->checkIn($volunteer, $ministry, [$q->id => true]);

        $this->assertFalse($result->passed());
        $this->assertSame('Please see staff.', $result->failureMessage());
        $this->assertFalse($result->visit->isOpen());
        $this->assertSame(Visit::CHECKOUT_SCREENING, $result->visit->checkout_method);
        $this->assertFalse($result->visit->passed_screening);
        $this->assertNull($volunteer->fresh()->openVisit);
    }

    public function test_every_active_question_must_be_answered(): void
    {
        ScreeningQuestion::factory()->create();
        ScreeningQuestion::factory()->create(['active' => false]);

        $this->expectException(InvalidArgumentException::class);
        $this->service->checkIn(Volunteer::factory()->create(), Ministry::factory()->create(), []);
    }

    public function test_inactive_volunteer_cannot_check_in(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->checkIn(Volunteer::factory()->inactive()->create(), Ministry::factory()->create());
    }

    public function test_check_in_closes_a_stale_open_visit(): void
    {
        $volunteer = Volunteer::factory()->create();
        $ministry = Ministry::factory()->create();

        $first = $this->service->checkIn($volunteer, $ministry)->visit;
        $second = $this->service->checkIn($volunteer, $ministry)->visit;

        $this->assertFalse($first->fresh()->isOpen());
        $this->assertTrue($second->fresh()->isOpen());
    }

    public function test_check_out(): void
    {
        $visit = $this->service->checkIn(Volunteer::factory()->create(), Ministry::factory()->create())->visit;

        $this->service->checkOut($visit, Visit::CHECKOUT_KIOSK);

        $this->assertFalse($visit->fresh()->isOpen());
        $this->assertSame(Visit::CHECKOUT_KIOSK, $visit->fresh()->checkout_method);
    }

    public function test_auto_check_out_only_closes_long_open_visits(): void
    {
        $ministry = Ministry::factory()->create();
        $old = Visit::create(['volunteer_id' => Volunteer::factory()->create()->id, 'ministry_id' => $ministry->id, 'checked_in_at' => now()->subMinutes(700)]);
        $recent = Visit::create(['volunteer_id' => Volunteer::factory()->create()->id, 'ministry_id' => $ministry->id, 'checked_in_at' => now()->subMinutes(30)]);

        $count = $this->service->autoCheckOut('test');

        $this->assertSame(1, $count);
        $this->assertSame(Visit::CHECKOUT_AUTO, $old->fresh()->checkout_method);
        // Closed at check-in + the configured credit, not at "now".
        $this->assertSame(60, $old->fresh()->duration_minutes);
        $this->assertTrue($recent->fresh()->isOpen());
        $this->assertDatabaseHas('auto_checkout_runs', ['triggered_by' => 'test', 'closed_count' => 1]);
    }

    public function test_auto_check_out_uses_settings_from_the_database(): void
    {
        app(\App\Support\CheckInSettings::class)->set('auto_checkout_minutes', 60);
        app(\App\Support\CheckInSettings::class)->set('auto_checkout_credit_minutes', 15);
        $visit = Visit::create(['volunteer_id' => Volunteer::factory()->create()->id, 'checked_in_at' => now()->subMinutes(90)]);

        $this->assertSame(1, $this->service->autoCheckOut('test'));
        $this->assertSame(15, $visit->fresh()->duration_minutes);
    }

    public function test_duration_is_stored_when_times_change(): void
    {
        $visit = Visit::create(['volunteer_id' => Volunteer::factory()->create()->id, 'checked_in_at' => now()->subMinutes(150)]);
        $this->assertNull($visit->duration_minutes);

        $visit->update(['checked_out_at' => now()]);
        $this->assertSame(150, $visit->fresh()->duration_minutes);

        $visit->update(['checked_in_at' => now()->subMinutes(30)]);
        $this->assertSame(30, $visit->fresh()->duration_minutes);
    }

    public function test_suggested_ministries_put_the_volunteers_own_picks_first(): void
    {
        [$popular, $last, $default, $inactive] = Ministry::factory()->count(4)->create();
        $inactive->update(['active' => false]);
        $volunteer = Volunteer::factory()->create(['last_ministry_id' => $last->id, 'default_ministry_id' => $default->id]);

        foreach (range(1, 3) as $i) {
            Visit::create(['volunteer_id' => Volunteer::factory()->create()->id, 'ministry_id' => $popular->id, 'checked_in_at' => now()->subDay(), 'checked_out_at' => now()]);
        }
        Visit::create(['volunteer_id' => $volunteer->id, 'ministry_id' => $inactive->id, 'checked_in_at' => now()->subDay(), 'checked_out_at' => now()]);

        $ids = $this->service->suggestedMinistries($volunteer)->pluck('id')->all();

        $this->assertSame([$default->id, $last->id, $popular->id], $ids);

        // Without a default (or with an inactive one) the last pick leads.
        $volunteer->update(['default_ministry_id' => $inactive->id]);
        $this->assertSame([$last->id, $popular->id], $this->service->suggestedMinistries($volunteer->fresh())->pluck('id')->all());
    }
}
