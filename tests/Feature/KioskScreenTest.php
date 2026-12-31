<?php

namespace Tests\Feature;

use App\Filament\Pages\CheckInSettingsPage;
use App\Livewire\KioskScreen;
use App\Models\Kiosk;
use App\Models\Ministry;
use App\Models\ScreeningQuestion;
use App\Models\Visit;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\CheckInSettings;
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
            ->assertSeeHtml('x-init="$nextTick(() => $el.focus())">Check out</button>')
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

    public function test_scanner_enter_code_enter_checks_in(): void
    {
        $vol = Volunteer::factory()->create(['badge_code' => '1234']);

        $this->kiosk()
            ->assertSeeHtml("if (term !== '') \$wire.submitSearch(term)")
            ->assertDontSeeHtml('wire:submit="submitSearch"')
            ->call('submitSearch', '')
            ->assertSet('step', 'start')
            // The scanned code arrives with the call, before the debounced search syncs.
            ->call('submitSearch', ' 1234 ')
            ->assertSet('step', 'ministry')
            ->assertSet('volunteerId', $vol->id);
    }

    public function test_check_in_and_out_record_which_kiosk(): void
    {
        $front = Kiosk::factory()->withToken('front-token')->create(['name' => 'Front desk']);
        Kiosk::factory()->withToken('back-token')->create(['name' => 'Warehouse']);
        $pantry = Ministry::factory()->create();
        Volunteer::factory()->create(['badge_code' => 'K1']);
        $at = fn (string $token) => Livewire::withCookie(config('checkin.kiosk.cookie'), $token)->test(KioskScreen::class);

        $at('front-token')->call('submitSearch', 'K1')->call('chooseMinistry', $pantry->id);
        $at('back-token')->call('submitSearch', 'K1')->call('checkOut');

        $visit = Visit::sole();
        $this->assertSame([$front->id, 'Kiosk - Front desk', 'Kiosk - Warehouse'],
            [$visit->kiosk_id, $visit->checkInLabel(), $visit->checkOutLabel()]);

        // Admins see it on the Check-ins list and the check-in's page; other methods are unchanged.
        $this->actingAs(\App\Models\User::factory()->create(['email' => 'admin@example.org']));
        Livewire::test(\App\Filament\Resources\Visits\Pages\ListVisits::class)->set('activeTab', 'all')
            ->assertSee(['Kiosk - Front desk', 'Kiosk - Warehouse']);
        $this->get(\App\Filament\Resources\Visits\VisitResource::getUrl('view', ['record' => $visit]))
            ->assertSee(['Kiosk - Front desk', 'Kiosk - Warehouse']);

        // A deleted kiosk, or an older check-out with no kiosk recorded, just says "Kiosk".
        Kiosk::whereKey($front->id)->delete();
        $this->assertSame('Kiosk', $visit->fresh()->checkInLabel());
        $this->assertSame('Auto', (new Visit(['checkout_method' => Visit::CHECKOUT_AUTO]))->checkOutLabel());
    }

    public function test_default_ministry_is_listed_first_and_preselected(): void
    {
        [$last, $default] = Ministry::factory()->count(2)->sequence(['name' => 'Bike Shop'], ['name' => 'Food Pantry'])->create();
        $vol = Volunteer::factory()->create(['badge_code' => '1234', 'default_ministry_id' => $default->id, 'last_ministry_id' => $last->id]);

        $html = $this->kiosk()->set('search', '1234')->call('submitSearch')
            ->assertSet('step', 'ministry')
            ->assertSeeInOrder(['Food Pantry', 'Your usual', 'Bike Shop'])
            ->html();

        // Only the default button is selected and focused, so Enter picks it.
        $this->assertSame(1, substr_count($html, 'x-init="$nextTick(() => $el.focus())"'));
        $this->assertMatchesRegularExpression('/btn-featured\s+selected\s*"[^<]*chooseMinistry\('.$default->id.'\)/', $html);
    }

    public function test_check_in_and_out_messages_are_customizable(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'admin@example.org']));
        Livewire::test(CheckInSettingsPage::class)
            ->assertSee('Leave blank for the default: Welcome, {first_name}!')
            ->set('data.checkin_title', 'Hello {name}')
            ->set('data.checkin_message', 'Enjoy {ministry}, {first_name}.')
            ->set('data.checkout_title', '  ')
            ->set('data.checkout_message', 'Bye {first_name}, thanks for helping with {ministry}!')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertNull(app(CheckInSettings::class)->customMessage('checkout_title'));

        $vol = Volunteer::factory()->create(['first_name' => 'Ana', 'last_name' => 'Ruiz', 'badge_code' => 'A1']);
        $m = Ministry::factory()->create(['name' => 'Food Pantry']);

        $this->kiosk()
            ->set('search', 'A1')->call('submitSearch')
            ->call('chooseMinistry', $m->id)
            ->assertSee('Hello Ana Ruiz')->assertSee('Enjoy Food Pantry, Ana.')
            ->assertDispatched('kiosk-feedback', tone: 'success', text: 'Hello Ana Ruiz. Enjoy Food Pantry, Ana.')
            ->call('startOver')
            ->set('search', 'A1')->call('submitSearch')
            ->call('checkOut')
            ->assertSee('Checked out')
            ->assertSee('Bye Ana, thanks for helping with Food Pantry!');
    }

    public function test_result_screen_time_is_a_setting_and_done_is_focused(): void
    {
        $vol = Volunteer::factory()->create(['badge_code' => 'D1']);
        $m = Ministry::factory()->create();

        $this->kiosk()
            ->set('search', 'D1')->call('submitSearch')->call('chooseMinistry', $m->id)
            ->assertSet('step', 'done')
            ->assertSeeHtml('$wire.startOver(), 6000)')
            ->assertSeeHtml('x-init="$nextTick(() => $el.focus())">Done</button>')
            ->call('startOver')
            ->assertSet('step', 'start');

        $this->actingAs(User::factory()->create(['email' => 'admin@example.org']));
        Livewire::test(CheckInSettingsPage::class)
            ->set('data.kiosk_done_seconds', 1)->call('save')->assertHasErrors(['data.kiosk_done_seconds'])
            ->set('data.kiosk_done_seconds', 15)->call('save')->assertHasNoErrors();

        Livewire::withCookie(config('checkin.kiosk.cookie'), 'kiosk-token')->test(KioskScreen::class)
            ->set('search', 'D1')->call('submitSearch')->call('checkOut')
            ->assertSeeHtml('$wire.startOver(), 15000)');
    }

    public function test_message_placeholders_tidy_up_when_empty(): void
    {
        $settings = app(CheckInSettings::class);
        $settings->setMessage('checkout_message', 'Thanks for {ministry} , {first_name}!');

        $this->assertSame('Thanks for, Sam!', $settings->message('checkout_message', ['first_name' => 'Sam', 'ministry' => null]));
        $this->assertSame('Welcome!', $settings->message('checkin_title', ['first_name' => '']));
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

    public function test_announcement_text_colors_show_on_the_kiosk_and_stay_safe(): void
    {
        \App\Models\Announcement::create([
            'title' => 'Welcome',
            'active' => true,
            'body' => '<p>Hello <span class="color" data-color="red">red</span>, <span class="color" data-color="#123456">custom</span> and '
                .'<span class="color" data-color="theme">theme</span>.</p>'
                .'<p><span class="color" data-color="red;background:url(https://evil.example/x)">sneaky</span></p>'
                .'<script>alert(1)</script><p onclick="alert(2)">click</p>',
        ]);

        $html = $this->kiosk()->html();

        $this->assertStringContainsString('class="color"', $html);
        $this->assertStringContainsString('--color: '.\Filament\Support\Colors\Color::Red[700], $html);
        $this->assertStringContainsString('--color: #123456', $html);
        $this->assertStringContainsString('--color: '.app(\App\Support\Branding::class)->color(), $html);

        // The bad color value gets no style at all (only an inert data attribute).
        $this->assertDoesNotMatchRegularExpression('/style="[^"]*(evil\\.example|url\\()/', $html);
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringContainsString('sneaky', $html);
    }

    public function test_announcement_editor_offers_text_colors(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['email' => 'admin@example.org']));

        \Livewire\Livewire::test(\App\Filament\Resources\Announcements\Pages\CreateAnnouncement::class)
            ->assertFormFieldExists('body', fn (\Filament\Forms\Components\RichEditor $field) => in_array('textColor', \Illuminate\Support\Arr::flatten($field->getToolbarButtons()), true)
                && array_key_exists('theme', $field->getTextColors())
                && $field->hasCustomTextColors());
    }
}
