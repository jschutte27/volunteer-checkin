<?php

namespace Tests\Feature;

use App\Filament\Pages\BrandingSettings;
use App\Filament\Pages\CheckInSettingsPage;
use App\Filament\Pages\Reports;
use App\Filament\Resources\Kiosks\Pages\ListKiosks;
use App\Filament\Resources\Visits\Pages\ListVisits;
use App\Filament\Resources\Volunteers\Pages\CreateVolunteer;
use App\Filament\Resources\Volunteers\Pages\EditVolunteer;
use App\Filament\Resources\Volunteers\Pages\ListVolunteers;
use App\Filament\Resources\Volunteers\Pages\ViewVolunteer;
use App\Filament\Resources\Visits\Tables\VisitsTable;
use App\Filament\Widgets\MinistryTotals;
use App\Filament\Widgets\DailyTotals;
use App\Filament\Widgets\VolunteerMinistryTotals;
use App\Filament\Widgets\VolunteerTotals;
use App\Models\Kiosk;
use App\Models\Ministry;
use App\Models\User;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Support\Branding;
use App\Support\CheckInSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['email' => 'admin@example.org']));

        $volunteer = Volunteer::factory()->create();
        $ministry = Ministry::factory()->create();
        Visit::create(['volunteer_id' => $volunteer->id, 'ministry_id' => $ministry->id, 'checked_in_at' => now()->subHours(3), 'checked_out_at' => now()->subHour()]);
        Visit::create(['volunteer_id' => $volunteer->id, 'ministry_id' => $ministry->id, 'checked_in_at' => now()->subMinutes(20)]);
    }

    public function test_admin_pages_render(): void
    {
        $volunteer = Volunteer::first();

        foreach ([
            '/admin', '/admin/reports', '/admin/settings/branding', '/admin/settings/check-in',
            '/admin/visits', '/admin/volunteers', "/admin/volunteers/{$volunteer->id}",
            '/admin/ministries', '/admin/screening-questions', '/admin/announcements', '/admin/kiosks',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_visits_can_be_filtered_by_duration_and_out_by(): void
    {
        $volunteer = Volunteer::first();
        $long = Visit::create(['volunteer_id' => $volunteer->id, 'checked_in_at' => now()->subHours(12), 'checked_out_at' => now()->subHours(1), 'checkout_method' => Visit::CHECKOUT_AUTO]);
        $short = Visit::create(['volunteer_id' => $volunteer->id, 'checked_in_at' => now()->subHours(5), 'checked_out_at' => now()->subHours(4)->subMinutes(30), 'checkout_method' => Visit::CHECKOUT_KIOSK]);
        $twoHours = Visit::where('duration_minutes', 120)->first();
        $open = Visit::whereNull('checked_out_at')->first();

        Livewire::test(ListVisits::class)->set('activeTab', 'all')
            ->filterTable('duration', ['min_hours' => 2, 'max_hours' => 10])
            ->assertCanSeeTableRecords([$twoHours])
            ->assertCanNotSeeTableRecords([$long, $short, $open]);

        Livewire::test(ListVisits::class)->set('activeTab', 'all')
            ->filterTable('duration', ['min_hours' => '', 'max_hours' => 0.5])
            ->assertCanSeeTableRecords([$short])
            ->assertCanNotSeeTableRecords([$long, $twoHours, $open]);

        Livewire::test(ListVisits::class)->set('activeTab', 'all')
            ->filterTable('checkout_method', [Visit::CHECKOUT_AUTO])
            ->assertCanSeeTableRecords([$long])
            ->assertCanNotSeeTableRecords([$short, $twoHours, $open]);

        Livewire::test(ListVisits::class)->set('activeTab', 'all')
            ->filterTable('checkout_method', [Visit::CHECKOUT_KIOSK, VisitsTable::STILL_HERE])
            ->assertCanSeeTableRecords([$short, $open])
            ->assertCanNotSeeTableRecords([$long, $twoHours]);

        Livewire::test(ListVisits::class)->set('activeTab', 'all')->sortTable('duration', 'desc')->assertOk();
    }

    public function test_report_widgets_render_with_filters(): void
    {
        $filters = ['preset' => 'last_7', 'ministry_ids' => [Ministry::first()->id]];

        Livewire::test(VolunteerTotals::class, ['pageFilters' => $filters])->assertOk()->assertSee(Volunteer::first()->last_name);
        Livewire::test(MinistryTotals::class, ['pageFilters' => $filters])->assertOk()->assertSee(Ministry::first()->name);
        Livewire::test(DailyTotals::class, ['pageFilters' => $filters])->assertOk()->assertSee(now()->format('M j, Y'));
        Livewire::test(Reports::class)->set('filters.preset', 'custom')->assertOk();
    }

    public function test_hours_by_volunteer_and_ministry(): void
    {
        $vol = Volunteer::first();
        $pantry = Ministry::first();
        $shop = Ministry::factory()->create(['name' => 'Bike Shop']);
        // Setup gave 2 hours in the pantry (plus an open visit). Add 1.5 + 0.5 hours in the shop.
        foreach ([90, 30] as $minutes) {
            Visit::create(['volunteer_id' => $vol->id, 'ministry_id' => $shop->id,
                'checked_in_at' => now()->subDays(2), 'checked_out_at' => now()->subDays(2)->addMinutes($minutes)]);
        }
        $other = Volunteer::factory()->create(['last_name' => 'Zimmer']);
        Visit::create(['volunteer_id' => $other->id, 'ministry_id' => $pantry->id,
            'checked_in_at' => now()->subDays(40), 'checked_out_at' => now()->subDays(40)->addHour()]);

        Livewire::test(VolunteerMinistryTotals::class, ['pageFilters' => ['preset' => 'last_30']])
            ->assertOk()
            ->assertSee('Hours by volunteer and ministry')
            ->assertSeeInOrder([$vol->full_name, 'Bike Shop', '2.0', '2', $vol->full_name, $pantry->name, '2.0', '1'])
            ->assertDontSee('Zimmer') // outside the period
            ->sortTable('period_minutes', 'desc')->assertOk()
            ->searchTable($vol->last_name)->assertOk()
            ->callTableAction('csv')->assertFileDownloaded();

        Livewire::test(VolunteerMinistryTotals::class, ['pageFilters' => ['preset' => 'last_30', 'ministry_ids' => [$shop->id]]])
            ->assertSee('Bike Shop')->assertDontSee($pantry->name);
    }

    public function test_report_tables_start_collapsed_on_the_reports_page_only(): void
    {
        $html = Livewire::test(VolunteerMinistryTotals::class, ['collapsible' => true])->html();
        $this->assertStringContainsString('fi-collapsible', $html);
        $this->assertMatchesRegularExpression('/isCollapsed:\s+true/', $html);

        // The dashboard's ministry table stays open.
        $this->assertStringNotContainsString('fi-collapsible', Livewire::test(MinistryTotals::class)->html());
        // The Reports page asks for its tables collapsible (widgets load lazily, so check the config).
        $this->get('/admin/reports')->assertOk();
        $configs = collect((new Reports)->getWidgets())->filter(fn ($w) => $w instanceof \Filament\Widgets\WidgetConfiguration);
        $this->assertSame(4, $configs->filter(fn ($w) => $w->getProperties()['collapsible'] ?? false)->count());
    }

    public function test_csv_downloads(): void
    {
        Livewire::test(Reports::class)->callAction('visitsCsv')->assertFileDownloaded();
        Livewire::test(VolunteerTotals::class)->callTableAction('csv')->assertFileDownloaded();
    }

    public function test_check_in_settings_are_saved_to_the_database(): void
    {
        Livewire::test(CheckInSettingsPage::class)
            ->set('data.auto_checkout_minutes', 480)
            ->set('data.kiosk_idle_reset_seconds', 5) // below minimum
            ->call('save')
            ->assertHasErrors(['data.kiosk_idle_reset_seconds']);

        Livewire::test(CheckInSettingsPage::class)
            ->set('data.auto_checkout_minutes', 480)
            ->set('data.kiosk_token_ttl_days', 7)
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(CheckInSettings::class);
        $this->assertSame(480, $settings->autoCheckoutMinutes());
        $this->assertSame(7, $settings->kioskTokenTtlDays());
        $this->assertSame(config('checkin.kiosk.pairing_ttl_minutes'), $settings->kioskPairingTtlMinutes());
    }

    public function test_logo_upload_is_stored_and_served(): void
    {
        Livewire::test(BrandingSettings::class)
            ->set('data.title', 'Love INC')
            ->set('data.tagline', 'Serving together')
            ->set('data.logo', UploadedFile::fake()->createWithContent('logo.png', base64_decode(self::PNG)))
            ->call('save')
            ->assertHasNoErrors();

        $branding = app(Branding::class);
        $this->assertTrue($branding->hasLogo());
        $this->assertSame('Love INC', $branding->title());

        $this->get($branding->logoUrl())
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get('/admin')->assertSee($branding->logoUrl(), false);
    }

    public function test_non_images_are_rejected_as_logo(): void
    {
        $branding = app(Branding::class);

        $this->assertFalse($branding->storeLogo('<svg onload="alert(1)"></svg>'));
        $this->assertFalse($branding->storeLogo('not an image'));
        $this->assertFalse($branding->hasLogo());
        $this->get('/branding/logo')->assertNotFound();
    }

    public function test_logo_and_title_show_on_the_kiosk_pairing_page(): void
    {
        $branding = app(Branding::class);
        $branding->storeLogo(base64_decode(self::PNG));
        $branding->update('Love INC Check-In', null);

        auth()->logout();
        $this->get('/kiosk/pair')
            ->assertSee('Love INC Check-In')
            ->assertSee($branding->logoUrl(), false)
            ->assertDontSee(Branding::DEFAULT_TAGLINE);
    }

    public function test_theme_colour_applies_to_kiosk_and_admin(): void
    {
        Livewire::test(BrandingSettings::class)
            ->set('data.color', 'not-a-colour')
            ->call('save')
            ->assertHasErrors(['data.color']);

        Livewire::test(BrandingSettings::class)
            ->set('data.color', '#F5D90A')
            ->call('save')
            ->assertHasNoErrors();

        $branding = app(Branding::class);
        $this->assertSame('#f5d90a', $branding->color());
        // A light colour gets dark text.
        $this->assertStringContainsString('--primary-ink: #1f2933', $branding->cssVariables());

        auth()->logout();
        $this->get('/kiosk/pair')->assertSee('--primary: #f5d90a', false);
    }

    public function test_dark_theme_colour_gets_white_text_and_empty_resets(): void
    {
        $branding = app(Branding::class);
        $branding->setColor('#1e3a8a');
        $this->assertStringContainsString('--primary-ink: #ffffff', $branding->cssVariables());

        $branding->setColor(null);
        $this->assertSame(Branding::DEFAULT_COLOR, $branding->color());
    }

    public function test_kiosk_audio_settings(): void
    {
        Livewire::test(CheckInSettingsPage::class)
            ->assertSet('data.kiosk_speak_title', true)
            ->assertSet('data.kiosk_speak_message', true)
            ->set('data.kiosk_speak_title', false)
            ->set('data.kiosk_speak_message', false)
            ->set('data.kiosk_speech_rate', 120)
            ->set('data.kiosk_audio_volume', 50)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(
            ['tones' => true, 'speech' => false, 'volume' => 0.5, 'rate' => 1.2],
            app(CheckInSettings::class)->kioskAudio(),
        );

        \App\Models\Kiosk::factory()->withToken('t')->create();
        $this->withCookie(config('checkin.kiosk.cookie'), 't')
            ->get('/kiosk')
            ->assertSee('window.kioskAudio', false)
            ->assertSee('"speech":false', false);
    }

    public function test_heading_and_message_are_spoken_separately(): void
    {
        $settings = app(CheckInSettings::class);
        $this->assertSame('Welcome, Ana! You\'re in.', $settings->spokenText('Welcome, Ana!', "You're in."));

        $settings->setEnabled('kiosk_speak_message', false);
        $this->assertSame('Welcome, Ana!', $settings->spokenText('Welcome, Ana!', "You're in."));
        $this->assertTrue($settings->kioskAudio()['speech']);

        $settings->setEnabled('kiosk_speak_message', true);
        $settings->setEnabled('kiosk_speak_title', false);
        $this->assertSame("You're in.", $settings->spokenText('Welcome, Ana!', "You're in."));

        $settings->setEnabled('kiosk_speak_message', false);
        $this->assertSame('', $settings->spokenText('Welcome, Ana!', "You're in."));
        $this->assertFalse($settings->kioskAudio()['speech']);
    }

    public function test_old_speech_switch_carries_over_until_saved(): void
    {
        app(\App\Support\Settings::class)->set('checkin.kiosk_speech_enabled', '0');
        $settings = app(CheckInSettings::class);

        $this->assertFalse($settings->enabled('kiosk_speak_title'));
        $this->assertFalse($settings->enabled('kiosk_speak_message'));

        $settings->setEnabled('kiosk_speak_title', true);
        $this->assertTrue($settings->enabled('kiosk_speak_title'));
    }

    public function test_ministry_wording_and_category_can_be_picked_or_created(): void
    {
        // Visible text only: internal class names (Ministries\ListMinistries) appear in attributes.
        $this->get('/admin/ministries')->assertOk()->assertSeeText('Ministries');
        $this->get('/admin/ministries/create')->assertOk()->assertSeeText('Create Ministry');

        // No visible "area"/"areas" left on the main pages.
        foreach (['/admin/ministries', '/admin/ministries/create', '/admin/visits', '/admin/reports', '/admin/volunteers/create'] as $url) {
            $text = strip_tags(preg_replace('#<(script|style)\b.*?</\1>#si', '', $this->get($url)->getContent()));
            $this->assertDoesNotMatchRegularExpression('/\bareas?\b/i', $text, $url);
        }

        Ministry::factory()->create(['name' => 'Pantry', 'category' => 'Food']);

        Livewire::test(\App\Filament\Resources\Ministries\Pages\CreateMinistry::class)
            ->assertFormFieldExists('category')
            ->fillForm(['name' => 'Soup Kitchen', 'category' => 'Food'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('Food', Ministry::where('name', 'Soup Kitchen')->value('category'));

        Livewire::test(\App\Filament\Resources\Ministries\Pages\CreateMinistry::class)
            ->callFormComponentAction('category', 'createOption', ['category' => '  Office  '])
            ->assertFormSet(['category' => 'Office'])
            ->fillForm(['name' => 'Front Desk'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('Office', Ministry::where('name', 'Front Desk')->value('category'));
    }

    public function test_volunteer_remote_sign_in_and_emergency_contact(): void
    {
        $vol = Volunteer::factory()->create(['email' => 'pat@example.org']);

        Livewire::test(EditVolunteer::class, ['record' => $vol->getRouteKey()])
            ->assertFormSet(['remote_login' => false])
            ->fillForm(['remote_login' => true, 'emergency_contact_name' => 'Sam Lee', 'emergency_contact_phone' => '555-0142'])
            ->call('save')
            ->assertHasNoFormErrors();

        $vol->refresh();
        $this->assertSame([true, 'Sam Lee', '555-0142'], [$vol->remote_login, $vol->emergency_contact_name, $vol->emergency_contact_phone]);

        Livewire::test(ViewVolunteer::class, ['record' => $vol->getRouteKey()])
            ->assertSee(['Remote sign-in', 'Emergency contact name', 'Sam Lee', '555-0142']);
    }

    public function test_badge_numbers_are_generated_when_blank(): void
    {
        // Old badges sit below the start, and codes with letters are ignored.
        Volunteer::query()->update(['badge_code' => null]);
        Volunteer::factory()->create(['badge_code' => '5393']);
        Volunteer::factory()->create(['badge_code' => 'V99999']);

        Livewire::test(CreateVolunteer::class)
            ->assertSee('Leave blank to give them the next badge number.')
            ->fillForm(['first_name' => 'Ann', 'last_name' => 'Lee', 'badge_code' => ''])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame('6000', Volunteer::where('first_name', 'Ann')->value('badge_code'));

        // Typed codes are kept; the next number follows the highest one at or above the start.
        $typed = Volunteer::factory()->create(['badge_code' => '6100']);
        $this->assertSame('6100', $typed->badge_code);
        $this->assertSame('6101', Volunteer::factory()->create(['badge_code' => null])->badge_code);

        // Clearing a code on edit hands out a new one.
        $ann = Volunteer::where('first_name', 'Ann')->sole();
        Livewire::test(EditVolunteer::class, ['record' => $ann->getRouteKey()])
            ->fillForm(['badge_code' => ''])->call('save')->assertHasNoFormErrors();
        $this->assertSame('6102', $ann->fresh()->badge_code);
    }

    public function test_badge_number_start_and_switch_are_settings(): void
    {
        Livewire::test(CheckInSettingsPage::class)
            ->assertSee(['Badges', 'Number badges automatically', 'Badge numbers start at'])
            ->assertSet('data.badge_number_start', 6000)
            ->assertSet('data.auto_badge_numbers', true)
            ->set('data.badge_number_start', 8000)
            ->call('save')->assertHasNoErrors();
        $this->assertSame('8000', Volunteer::factory()->create(['badge_code' => null])->badge_code);

        Livewire::test(CheckInSettingsPage::class)->set('data.auto_badge_numbers', false)->call('save');
        $this->assertNull(Volunteer::factory()->create(['badge_code' => null])->badge_code);
        Livewire::test(CreateVolunteer::class)->assertDontSee('Leave blank to give them the next badge number.');
    }

    public function test_bulk_edit_volunteers(): void
    {
        $pantry = Ministry::first();
        [$a, $b] = Volunteer::factory()->count(2)->create();
        $untouched = Volunteer::factory()->create();
        Volunteer::query()->update(['badge_code' => null]);

        $list = fn () => Livewire::test(ListVolunteers::class);

        // Nobody is waiting for approval, so "Approve selected" is hidden.
        $list()->assertTableBulkActionHidden('approveSelected')
            ->assertSee(['Set remote sign-in on or off', 'Set active or inactive']);
        $a->forceFill(['approved_at' => null])->save();
        $list()->assertTableBulkActionVisible('approveSelected');
        $a->approve();

        $list()->callTableBulkAction('setRemoteLogin', [$a, $b], ['remote_login' => true])->assertNotified('Updated 2 volunteers');
        $list()->callTableBulkAction('setDefaultMinistry', [$a, $b], ['default_ministry_id' => $pantry->id]);
        $list()->callTableBulkAction('setActive', [$a, $b], ['active' => false]);

        foreach ([$a->fresh(), $b->fresh()] as $v) {
            $this->assertSame([true, $pantry->id, false], [$v->remote_login, $v->default_ministry_id, $v->active]);
            $this->assertNull($v->badge_code); // a bulk edit changes only that field
        }
        $this->assertSame([false, null, true], [$untouched->fresh()->remote_login, $untouched->fresh()->default_ministry_id, $untouched->fresh()->active]);

        // Clearing the default ministry (inactive volunteers are hidden by default, so show all).
        $list()->set('tableFilters.active.value', null)
            ->callTableBulkAction('setDefaultMinistry', [$a], ['default_ministry_id' => null]);
        $this->assertNull($a->fresh()->default_ministry_id);
    }

    public function test_deleted_volunteers_check_ins_move_to_deleted_volunteer(): void
    {
        $withVisits = Volunteer::first(); // setUp gave them 2 check-ins, 2 hours
        $none = Volunteer::factory()->create();

        Livewire::test(ListVolunteers::class)
            ->mountTableBulkAction('delete', [$withVisits, $none])
            ->assertMountedActionModalSee('Their 2 check-ins (2.0 hours) are kept under')
            ->callMountedTableAction();

        $placeholder = Volunteer::where('placeholder', true)->sole();
        $this->assertSame('Deleted volunteer', $placeholder->full_name);
        $this->assertSame([$placeholder->id], Volunteer::pluck('id')->all());
        $this->assertSame(2, Visit::where('volunteer_id', $placeholder->id)->count());
        $this->assertNull($placeholder->badge_code);

        // A second deletion reuses it; the edit page's delete works the same way.
        $next = Volunteer::factory()->create();
        Visit::create(['volunteer_id' => $next->id, 'ministry_id' => Ministry::first()->id,
            'checked_in_at' => now()->subHours(2), 'checked_out_at' => now()->subHour()]);
        Livewire::test(EditVolunteer::class, ['record' => $next->getRouteKey()])
            ->assertActionVisible('delete')
            ->callAction('delete');
        $this->assertSame(1, Volunteer::where('placeholder', true)->count());
        $this->assertSame(3, Visit::where('volunteer_id', $placeholder->id)->count());

        // It can't be deleted, bulk-edited or used to check in, and reports still count the hours.
        Livewire::test(EditVolunteer::class, ['record' => $placeholder->getRouteKey()])->assertActionHidden('delete');
        $this->assertFalse($placeholder->delete());
        Livewire::test(ListVolunteers::class)->set('tableFilters.active.value', null)
            ->callTableBulkAction('setActive', [$placeholder], ['active' => true])
            ->callTableBulkAction('delete', [$placeholder]);
        $this->assertFalse($placeholder->fresh()->active);
        $this->assertFalse(Volunteer::active()->whereKey($placeholder->id)->exists());
        $this->assertEquals(3, Volunteer::whereKey($placeholder->id)->sole()->visits()->countable()->sum('duration_minutes') / 60);

        $this->get(route('filament.admin.reports.print', ['preset' => 'last_7']))
            ->assertSee('<td>Deleted volunteer</td>', false);
    }

    public function test_rows_per_page_offers_100_and_is_remembered_per_admin(): void
    {
        Livewire::test(ListVolunteers::class)
            ->assertSet('tableRecordsPerPage', 10)
            ->set('tableRecordsPerPage', 100)
            ->assertSet('tableRecordsPerPage', 100);
        $this->assertSame(100, auth()->user()->fresh()->tableRowsPerPage(ListVolunteers::class));

        // A new session (signed out and back in) still gets 100; other tables keep their default.
        session()->flush();
        Livewire::test(ListVolunteers::class)->assertSet('tableRecordsPerPage', 100);
        Livewire::test(ListVisits::class)->set('activeTab', 'all')->assertSet('tableRecordsPerPage', 10);
        Livewire::test(VolunteerTotals::class)->set('tableRecordsPerPage', 100)->assertOk();
    }

    public function test_kiosk_row_action_says_edit(): void
    {
        $kiosk = Kiosk::factory()->create();

        Livewire::test(ListKiosks::class)
            ->assertTableActionExists('edit', record: $kiosk)
            ->assertDontSee('Rename');
    }

    public function test_form_and_detail_sections_span_the_full_width(): void
    {
        // Resource forms are a 2-column grid; a Section must span both columns
        // or every field gets squeezed into half the page.
        foreach (glob(app_path('Filament/{Resources/*/Schemas,Pages}/*.php'), GLOB_BRACE) as $file) {
            preg_match_all('/Section::make\([^)]*\)(?:\s*->\w+\([^;]*?\))*?/s', file_get_contents($file), $m, PREG_OFFSET_CAPTURE);
            foreach ($m[0] as [$match, $offset]) {
                $chain = substr(file_get_contents($file), $offset, 400);
                $this->assertStringContainsString('columnSpanFull()', strtok($chain, ';') ?: $chain, basename($file).': '.$match);
            }
        }
    }
}
