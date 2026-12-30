<?php

namespace Tests\Feature;

use App\Livewire\VolunteerScreen;
use App\Models\Ministry;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Support\CheckInSettings;
use App\Support\VolunteerSession;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SelfEditTest extends TestCase
{
    use RefreshDatabase;

    private Volunteer $jane;

    private Ministry $pantry;

    private Ministry $office;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 15:00'));

        $this->pantry = Ministry::factory()->create(['name' => 'Food Pantry']);
        $this->office = Ministry::factory()->create(['name' => 'Office']);
        $this->jane = Volunteer::factory()->remoteLogin()->create(['first_name' => 'Jane', 'email' => 'jane@example.org', 'default_ministry_id' => $this->pantry->id]);
        app(VolunteerSession::class)->login('jane@example.org');
        app(CheckInSettings::class)->setEnabled('self_edit_enabled', true);
    }

    private function visit(string $in, int $minutes, array $attrs = []): Visit
    {
        $start = CarbonImmutable::parse($in);

        return Visit::create($attrs + [
            'volunteer_id' => $this->jane->id, 'ministry_id' => $this->pantry->id,
            'checked_in_at' => $start, 'checked_out_at' => $start->addMinutes($minutes),
            'check_in_method' => Visit::CHECKIN_KIOSK, 'checkout_method' => Visit::CHECKOUT_AUTO,
        ]);
    }

    public function test_recent_check_ins_can_be_changed(): void
    {
        $visit = $this->visit('2026-12-14 09:00', 600); // auto check-out wrote 10 hours

        Livewire::test(VolunteerScreen::class)
            ->assertSee(['Your recent check-ins', 'Mon, Dec 14', '10.0', 'auto check-out', 'Change', 'Manually Add Time'])
            ->call('editVisit', $visit->id)
            ->assertSet('step', 'edit')
            ->assertSet('editDate', '2026-12-14')
            ->assertSet('editStart', '09:00')
            ->assertSet('editEnd', '19:00')
            ->set('editEnd', '12:30')
            ->set('editMinistryId', $this->office->id)
            ->call('saveVisit')
            ->assertHasNoErrors()
            ->assertSet('step', 'home')
            ->assertSee(['Check-in updated.', 'Office', '3.5']);

        $visit->refresh();
        $this->assertSame([210, $this->office->id], [$visit->duration_minutes, $visit->ministry_id]);
        $this->assertNotNull($visit->volunteer_edited_at);
        $this->assertSame(Visit::CHECKIN_KIOSK, $visit->check_in_method); // how they arrived is kept
    }

    public function test_admins_can_find_changed_check_ins(): void
    {
        $changed = $this->visit('2026-12-14 09:00', 60, ['volunteer_edited_at' => now()]);
        $plain = $this->visit('2026-12-13 09:00', 60);
        $this->actingAs(\App\Models\User::factory()->create(['email' => 'admin@example.org']));

        Livewire::test(\App\Filament\Resources\Visits\Pages\ListVisits::class)
            ->set('activeTab', 'all')
            ->assertSee('Changed by volunteer')
            ->filterTable('volunteer_edited', true)
            ->assertCanSeeTableRecords([$changed])
            ->assertCanNotSeeTableRecords([$plain]);
    }

    public function test_a_forgotten_check_in_can_be_added(): void
    {
        Livewire::test(VolunteerScreen::class)
            ->call('addVisit')
            ->assertSet('editMinistryId', $this->pantry->id) // their default ministry
            ->assertSet('editDate', '2026-12-15')
            ->set('editDate', '2026-12-13')
            ->set('editStart', '13:00')
            ->set('editEnd', '15:15')
            ->call('saveVisit')
            ->assertHasNoErrors()
            ->assertSee('Check-in added.');

        $visit = Visit::sole();
        $this->assertSame([Visit::CHECKIN_SELF_ADDED, Visit::CHECKOUT_SELF, 135, true],
            [$visit->check_in_method, $visit->checkout_method, $visit->duration_minutes, $visit->passed_screening]);
        $this->assertTrue($this->jane->fresh()->last_checked_in_at->eq('2026-12-13 13:00'));
    }

    public function test_a_check_in_can_be_entered_as_hours(): void
    {
        $this->visit('2026-12-13 09:00', 120); // a real 2-hour visit that morning

        Livewire::test(VolunteerScreen::class)
            ->call('addVisit')
            ->assertSee(['Start and end times', 'Number of hours'])
            ->set('editMode', 'hours')
            ->assertSee('e.g. 2.5')
            ->set('editDate', '2026-12-13')
            ->set('editHours', '2.5')
            ->call('saveVisit')
            ->assertHasNoErrors()
            ->assertSee(['Check-in added.', 'hours only', '2.5']);

        // Stored from midnight that day, for that long; it doesn't clash with the 9:00 visit.
        $visit = Visit::where('hours_only', true)->sole();
        $this->assertTrue($visit->checked_in_at->eq('2026-12-13 00:00'));
        $this->assertSame(150, $visit->duration_minutes);

        // Editing it opens in hours mode; "2:15" works too.
        Livewire::test(VolunteerScreen::class)
            ->call('editVisit', $visit->id)
            ->assertSet('editMode', 'hours')
            ->assertSet('editHours', '2.5')
            ->set('editHours', '2:15')
            ->call('saveVisit')->assertHasNoErrors();
        $this->assertSame(135, $visit->fresh()->duration_minutes);

        // Switching it to real times clears the flag.
        Livewire::test(VolunteerScreen::class)
            ->call('editVisit', $visit->id)
            ->set(['editMode' => 'times', 'editStart' => '13:00', 'editEnd' => '14:00'])
            ->call('saveVisit')->assertHasNoErrors();
        $this->assertFalse($visit->fresh()->hours_only);
        $this->assertSame(60, $visit->fresh()->duration_minutes);
    }

    public function test_hours_are_checked(): void
    {
        $this->visit('2026-12-14 00:30', 600); // 10 hours already that day
        $form = fn (array $f) => Livewire::test(VolunteerScreen::class)->call('addVisit')
            ->set(['editMode' => 'hours', 'editDate' => '2026-12-14', 'editHours' => '2', ...$f])->call('saveVisit');

        $form(['editHours' => ''])->assertHasErrors('hours');
        $form(['editHours' => 'lots'])->assertHasErrors('hours');
        $form(['editHours' => '0'])->assertHasErrors('hours');
        $form(['editHours' => '11'])->assertHasErrors('hours');          // longer than one visit can be (620 min)
        $form(['editDate' => '2026-12-16'])->assertHasErrors('date');    // future
        $form(['editDate' => '2026-12-01'])->assertHasErrors('date');    // too long ago
        $form(['editHours' => '10'])->assertNotSet('step', 'edit');      // 20 hours that day: fine
        $form(['editHours' => '5'])->assertHasErrors('hours');           // now 25: too many
        $this->assertSame(2, Visit::count());

        // Today works even early in the day (midnight + hours can still be ahead of now).
        $this->travelTo(CarbonImmutable::parse('2026-12-15 06:00'));
        $form(['editDate' => '2026-12-15', 'editHours' => '8'])->assertHasNoErrors();
    }

    public function test_hours_only_check_ins_show_as_such_for_admins(): void
    {
        $visit = $this->visit('2026-12-14 00:00', 150, ['hours_only' => true]);
        $this->actingAs(\App\Models\User::factory()->create(['email' => 'admin@example.org']));

        Livewire::test(\App\Filament\Resources\Visits\Pages\ListVisits::class)
            ->set('activeTab', 'all')
            ->assertSee('Hours only')
            ->assertDontSee('Dec 14, 12:00 AM');
        $this->get(\App\Filament\Resources\Visits\VisitResource::getUrl('view', ['record' => $visit]))
            ->assertSee('Hours only: 2.50 hours, no times given');
    }

    public function test_hours_this_month_last_month_and_this_year(): void
    {
        $this->visit('2026-12-14 09:00', 90);   // this month
        $this->visit('2026-11-20 09:00', 120);  // last month
        $this->visit('2026-02-02 09:00', 60);   // earlier this year
        $this->visit('2025-12-30 09:00', 600);  // last year: not counted

        Livewire::test(VolunteerScreen::class)
            ->assertSeeInOrder(['Check in', 'or', 'Manually Add Time', 'Your recent check-ins', 'Your hours',
                'This month', '1.5', 'Last month', '2.0', 'This year', '4.5']);

        // In January, "last month" is December of the year before.
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00'));
        Livewire::test(VolunteerScreen::class)
            ->assertSeeInOrder(['This month', '0.0', 'Last month', '1.5', 'This year', '0.0']);
    }

    public function test_times_are_checked(): void
    {
        $this->visit('2026-12-14 09:00', 120); // 9:00-11:00
        $form = fn (array $f) => Livewire::test(VolunteerScreen::class)->call('addVisit')
            ->set(['editDate' => '2026-12-14', 'editStart' => '13:00', 'editEnd' => '14:00', ...$f])->call('saveVisit');

        $form(['editStart' => ''])->assertHasErrors('start');
        $form(['editEnd' => '12:00'])->assertHasErrors('end');            // leaves before arriving
        $form(['editDate' => '2026-12-15', 'editStart' => '14:00', 'editEnd' => '16:00'])->assertHasErrors('end'); // future
        $form(['editStart' => '10:30'])->assertHasErrors('start');         // overlaps 9-11
        $form(['editDate' => '2026-12-01'])->assertHasErrors('date');      // older than 7 days
        $form(['editStart' => '06:00', 'editEnd' => '23:00'])->assertHasErrors('end'); // longer than one visit can be
        $form(['editMinistryId' => null])->assertHasErrors('ministry');
        $form(['editDate' => 'nonsense'])->assertHasErrors('start');

        $this->assertSame(1, Visit::count());
        $form([])->assertHasNoErrors();
        $this->assertSame(2, Visit::count());
    }

    public function test_what_can_be_changed_is_limited(): void
    {
        $old = $this->visit('2026-12-01 09:00', 60);
        $failed = $this->visit('2026-12-14 09:00', 0, ['passed_screening' => false, 'checkout_method' => Visit::CHECKOUT_SCREENING]);
        $open = Visit::create(['volunteer_id' => $this->jane->id, 'ministry_id' => $this->pantry->id, 'checked_in_at' => now()->subHour()]);
        $someoneElse = Visit::create(['volunteer_id' => Volunteer::factory()->create()->id, 'ministry_id' => $this->pantry->id,
            'checked_in_at' => now()->subDay(), 'checked_out_at' => now()->subDay()->addHour()]);

        $screen = Livewire::test(VolunteerScreen::class)->assertDontSee('>Change</button>', false);
        foreach ([$old, $failed, $open, $someoneElse] as $visit) {
            $screen->call('editVisit', $visit->id)->assertSet('step', 'home');
        }

        // The service refuses a save for a visit that isn't editable, however it's reached.
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(\App\Services\SelfEditService::class)->save($this->jane, $someoneElse, $this->pantry->id, '2026-12-14', '13:00', '14:00');
    }

    public function test_the_edited_check_in_cant_be_swapped_from_the_browser(): void
    {
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        Livewire::test(VolunteerScreen::class)->set('editVisitId', 123);
    }

    public function test_nothing_can_be_changed_when_the_setting_is_off(): void
    {
        $visit = $this->visit('2026-12-14 09:00', 60);
        app(CheckInSettings::class)->setEnabled('self_edit_enabled', false);

        Livewire::test(VolunteerScreen::class)
            ->assertDontSee('Manually Add Time')
            ->assertDontSee('>Change</button>', false)
            ->call('editVisit', $visit->id)->assertSet('step', 'home')
            ->call('addVisit')->assertSet('step', 'home');
    }

    public function test_setting_is_on_the_check_in_settings_page(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['email' => 'admin@example.org']));

        Livewire::test(\App\Filament\Pages\CheckInSettingsPage::class)
            ->assertSee(['Let volunteers fix their recent check-ins', 'Volunteers can fix check-ins from the last'])
            ->assertSet('data.self_edit_days', 7)
            ->set('data.self_edit_days', 3)
            ->call('save')->assertHasNoErrors();
        $this->assertSame(3, app(CheckInSettings::class)->selfEditDays());
    }
}
