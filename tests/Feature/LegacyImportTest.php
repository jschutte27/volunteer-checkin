<?php

namespace Tests\Feature;

use App\Filament\Imports\MinistryImporter;
use App\Filament\Imports\VisitImporter;
use App\Filament\Imports\VolunteerImporter;
use App\Filament\Resources\Ministries\Pages\ListMinistries;
use App\Filament\Resources\Visits\Pages\ListVisits;
use App\Filament\Resources\Volunteers\Pages\ListVolunteers;
use App\Models\Ministry;
use App\Models\User;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Support\CheckInSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LegacyImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Filament imports belong to the signed-in user.
        $this->actingAs(User::factory()->create(['email' => 'admin@example.org']));
    }

    private function importMinistries(): void
    {
        foreach ([[1, 'Food Pantry'], [5, 'Computers'], [9, 'Bike']] as [$id, $name]) {
            MinistryImporter::test()->import(['legacy_id' => $id, 'name' => $name, 'active' => '1'])->assertImported();
        }
    }

    private function importVolunteer(array $row = []): \Filament\Actions\Testing\TestableImport
    {
        return VolunteerImporter::test()->import($row + [
            'legacy_id' => 100, 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => '',
            'cell_phone' => '555-0100', 'home_phone' => '', 'comment' => 'Mornings', 'active' => '1',
            'default_ministry' => 'Food Pantry',
        ]);
    }

    private function visitRow(array $row = []): array
    {
        return $row + [
            'legacy_id' => 7000, 'volunteer_legacy_id' => 100, 'ministry' => 'Food Pantry',
            'checked_in_at' => '2024-03-01 09:00:00', 'checked_out_at' => '2024-03-01 12:30:00',
            'auto_checkout' => '0', 'comment' => '',
        ];
    }

    public function test_list_pages_have_import_buttons(): void
    {
        Livewire::test(ListMinistries::class)->assertActionExists('import');
        Livewire::test(ListVolunteers::class)->assertActionExists('import');
        Livewire::test(ListVisits::class)->assertActionExists('import');
    }

    public function test_ministries_import_and_reimport_updates(): void
    {
        $this->importMinistries();
        $this->assertSame(3, Ministry::count());

        // Same legacy id, renamed: updated, not duplicated. Name match works without an id.
        MinistryImporter::test()->import(['legacy_id' => 9, 'name' => 'Bikes', 'active' => '0'])->assertImported();
        MinistryImporter::test()->import(['legacy_id' => '', 'name' => 'FOOD PANTRY', 'active' => ''])->assertImported();

        $this->assertSame(3, Ministry::count());
        $this->assertFalse(Ministry::where('legacy_id', 9)->sole()->active);
        $this->assertSame('Bikes', Ministry::where('legacy_id', 9)->value('name'));
        // Matched by name (any case): the CSV's spelling wins, blank "active" keeps the old value.
        $this->assertTrue(Ministry::where('legacy_id', 1)->sole()->active);
        $this->assertSame('FOOD PANTRY', Ministry::where('legacy_id', 1)->value('name'));
    }

    public function test_volunteers_import_approved_and_reimport_never_clears_values(): void
    {
        $this->importMinistries();
        $this->importVolunteer()->assertImported();

        $ada = Volunteer::sole();
        $this->assertSame(100, $ada->legacy_id);
        $this->assertSame('555-0100', $ada->cell_phone);
        $this->assertSame(Ministry::where('name', 'Food Pantry')->value('id'), $ada->default_ministry_id);
        $this->assertFalse($ada->isPendingApproval());

        // Later: a spreadsheet adding emails by legacy id. Blank cells keep existing values.
        VolunteerImporter::test(['legacy_id' => 'legacy_id', 'email' => 'email', 'cell_phone' => 'cell_phone'])
            ->import(['legacy_id' => 100, 'email' => 'Ada@Example.org', 'cell_phone' => ''])->assertImported();
        $this->assertSame('ada@example.org', $ada->fresh()->email);
        $this->assertSame('555-0100', $ada->fresh()->cell_phone);

        // Re-running the original export doesn't wipe the email.
        $this->importVolunteer()->assertImported();
        $this->assertSame(1, Volunteer::count());
        $this->assertSame('ada@example.org', $ada->fresh()->email);

        // Emergency contact and remote sign-in can come from a spreadsheet too.
        VolunteerImporter::test(['legacy_id' => 'legacy_id', 'emergency_contact_name' => 'emergency_contact_name',
            'emergency_contact_phone' => 'emergency_contact_phone', 'remote_login' => 'remote_login'])
            ->import(['legacy_id' => 100, 'emergency_contact_name' => 'Charles Babbage',
                'emergency_contact_phone' => '555-0199', 'remote_login' => 'no'])->assertImported();
        $ada->refresh();
        $this->assertSame(['Charles Babbage', '555-0199', false], [$ada->emergency_contact_name, $ada->emergency_contact_phone, $ada->remote_login]);

        // Unknown default ministry is ignored, not a failure.
        $this->importVolunteer(['legacy_id' => 101, 'first_name' => 'Bob', 'default_ministry' => 'Nope'])->assertImported();
        $this->assertNull(Volunteer::where('legacy_id', 101)->value('default_ministry_id'));
    }

    public function test_volunteer_export_follows_the_list_and_reimports(): void
    {
        $this->importMinistries();
        $pantry = Ministry::where('name', 'Food Pantry')->sole();
        $ada = Volunteer::factory()->create(['first_name' => 'Ada', 'last_name' => 'Lovelace', 'cell_phone' => '+1 555 0100',
            'default_ministry_id' => $pantry->id, 'badge_code' => '6001', 'comment' => '=HYPERLINK("x")']);
        $bob = Volunteer::factory()->create(['first_name' => 'Bob', 'last_name' => 'Babbage']);
        Volunteer::factory()->inactive()->create(['last_name' => 'Gone']);
        Volunteer::deletedPlaceholder();

        // Exports what the list shows: here, a search for Ada (inactive and the placeholder are left out anyway).
        $list = Livewire::test(ListVolunteers::class)->searchTable('Lovelace');
        $list->callAction('export')->assertFileDownloaded();
        ob_start();
        app(\App\Services\VolunteerExport::class)->download($list->instance()->getFilteredSortedTableQuery(), 'v.csv')->sendContent();
        $csv = ltrim(ob_get_clean(), "\xEF\xBB\xBF");
        $rows = array_map(fn ($line) => str_getcsv($line, escape: ''), array_filter(explode("\n", $csv)));

        $this->assertSame(array_keys(\App\Services\VolunteerExport::columns()), $rows[0]);
        $this->assertCount(2, $rows); // header + Ada
        $row = array_combine($rows[0], $rows[1]);
        $this->assertSame([(string) $ada->id, "'+1 555 0100", 'Food Pantry', '1', '0', '6001', "'=HYPERLINK(\"x\")"],
            [$row['id'], $row['cell_phone'], $row['default_ministry'], $row['active'], $row['remote_login'], $row['badge_code'], $row['comment']]);

        // Edit in a spreadsheet and import: updates Ada (by id), and the formula guard comes off again.
        $row['last_name'] = 'King';
        $row['remote_login'] = '1';
        $row['default_ministry'] = 'Computers';
        VolunteerImporter::test(array_combine(array_keys($row), array_keys($row)))->import($row)->assertImported();

        $ada->refresh();
        $this->assertSame(['King', '+1 555 0100', '=HYPERLINK("x")', true, 'Computers'],
            [$ada->last_name, $ada->cell_phone, $ada->comment, $ada->remote_login, $ada->defaultMinistry->name]);
        $this->assertSame(4, Volunteer::count()); // no duplicate
        $this->assertSame('Babbage', $bob->fresh()->last_name);
    }

    public function test_volunteers_are_matched_by_badge_code(): void
    {
        $ada = Volunteer::factory()->create(['first_name' => 'Ada', 'badge_code' => '1234', 'email' => null, 'legacy_id' => null]);
        $map = ['badge_code' => 'badge_code', 'cell_phone' => 'cell_phone', 'first_name' => 'first_name', 'last_name' => 'last_name'];

        // No id, legacy id or email: the badge number finds Ada.
        VolunteerImporter::test($map)->import(['badge_code' => ' 1234 ', 'cell_phone' => '555-0199', 'first_name' => 'Ada', 'last_name' => 'Byron'])
            ->assertImported();
        $this->assertSame(1, Volunteer::count());
        $this->assertSame(['555-0199', 'Byron', '1234'], [$ada->fresh()->cell_phone, $ada->fresh()->last_name, $ada->fresh()->badge_code]);

        // An unknown badge number is a new volunteer with that badge.
        VolunteerImporter::test($map)->import(['badge_code' => '7777', 'cell_phone' => '', 'first_name' => 'Bob', 'last_name' => 'New'])
            ->assertImported();
        $this->assertSame('Bob', Volunteer::where('badge_code', '7777')->value('first_name'));

        // The legacy id still wins over the badge code.
        $old = Volunteer::factory()->create(['legacy_id' => 42, 'badge_code' => '42']);
        VolunteerImporter::test(['legacy_id' => 'legacy_id', 'badge_code' => 'badge_code', 'comment' => 'comment'])
            ->import(['legacy_id' => 42, 'badge_code' => '42', 'comment' => 'Matched'])->assertImported();
        $this->assertSame('Matched', $old->fresh()->comment);
        $this->assertSame(3, Volunteer::count());
    }

    public function test_new_volunteer_needs_a_name(): void
    {
        $import = $this->importVolunteer(['legacy_id' => 102, 'first_name' => '']);
        $this->assertTrue($import->errors()->has('first_name'));
    }

    public function test_check_ins_import_with_times_and_volunteer_last_seen(): void
    {
        $this->importMinistries();
        $this->importVolunteer();

        VisitImporter::test()->import($this->visitRow())->assertImported();

        $visit = Visit::sole();
        $this->assertSame(Visit::CHECKIN_IMPORT, $visit->check_in_method);
        $this->assertSame(Visit::CHECKOUT_IMPORT, $visit->checkout_method);
        $this->assertSame('2024-03-01 09:00', $visit->checked_in_at->format('Y-m-d H:i'));
        $this->assertSame(210, $visit->duration_minutes);
        $this->assertSame(Ministry::where('name', 'Food Pantry')->value('id'), $visit->ministry_id);

        $ada = Volunteer::sole();
        $this->assertSame('2024-03-01 09:00', $ada->last_checked_in_at->format('Y-m-d H:i'));

        // Re-import: updated in place. An older visit doesn't move "last seen" back.
        VisitImporter::test()->import($this->visitRow(['checked_out_at' => '2024-03-01 13:00:00']))->assertImported();
        VisitImporter::test()->import($this->visitRow(['legacy_id' => 6999, 'checked_in_at' => '2023-01-05 09:00:00', 'checked_out_at' => '2023-01-05 10:00:00']))->assertImported();
        $this->assertSame(2, Visit::count());
        $this->assertSame(240, Visit::where('legacy_id', 7000)->value('duration_minutes'));
        $this->assertSame('2024-03-01 09:00', $ada->fresh()->last_checked_in_at->format('Y-m-d H:i'));
    }

    public function test_auto_check_outs_and_missing_check_outs_get_the_credit(): void
    {
        $this->importMinistries();
        $this->importVolunteer();
        app(CheckInSettings::class)->set('auto_checkout_credit_minutes', 60);

        // Legacy auto check-out ~10.5 h -> credited 60 min.
        VisitImporter::test()->import($this->visitRow(['legacy_id' => 1, 'checked_out_at' => '2024-03-01 19:28:00', 'auto_checkout' => '1']))->assertImported();
        // Never checked out.
        VisitImporter::test()->import($this->visitRow(['legacy_id' => 2, 'checked_out_at' => '']))->assertImported();
        // Check-out before check-in.
        VisitImporter::test()->import($this->visitRow(['legacy_id' => 3, 'checked_out_at' => '2024-03-01 08:00:00']))->assertImported();

        foreach ([1, 2, 3] as $id) {
            $visit = Visit::where('legacy_id', $id)->sole();
            $this->assertSame(60, $visit->duration_minutes, "legacy {$id}");
            $this->assertSame(Visit::CHECKOUT_AUTO, $visit->checkout_method);
        }
        $this->assertSame(0, Visit::open()->count());

        // Option off: keep the recorded auto check-out time.
        VisitImporter::test(null, ['credit_auto_checkouts' => false])
            ->import($this->visitRow(['legacy_id' => 4, 'checked_out_at' => '2024-03-01 19:28:00', 'auto_checkout' => '1']))->assertImported();
        $this->assertSame(628, Visit::where('legacy_id', 4)->value('duration_minutes'));
        $this->assertSame(Visit::CHECKOUT_AUTO, Visit::where('legacy_id', 4)->value('checkout_method'));
    }

    public function test_ministry_names_match_loosely_and_unknown_rows_fail_with_a_reason(): void
    {
        $this->importMinistries();
        $this->importVolunteer();

        VisitImporter::test()->import($this->visitRow(['legacy_id' => 10, 'ministry' => 'computer']))->assertImported();
        $this->assertSame(Ministry::where('name', 'Computers')->value('id'), Visit::where('legacy_id', 10)->value('ministry_id'));

        VisitImporter::test()->import($this->visitRow(['legacy_id' => 11, 'ministry' => '']))->assertImported();
        $this->assertNull(Visit::where('legacy_id', 11)->value('ministry_id'));

        VisitImporter::test()->import($this->visitRow(['legacy_id' => 12, 'ministry' => 'Basket Weaving']))
            ->assertHasRowFailure('No ministry named "Basket Weaving". Add it (or fix the name) and import this row again.');
        VisitImporter::test()->import($this->visitRow(['legacy_id' => 13, 'volunteer_legacy_id' => 999]))
            ->assertHasRowFailure('No volunteer with legacy ID 999. Import volunteers first.');
        VisitImporter::test()->import($this->visitRow(['legacy_id' => 14, 'volunteer_legacy_id' => '']))
            ->assertHasRowFailure('Each row needs volunteer_legacy_id or volunteer_email.');

        $this->assertSame(2, Visit::count());
    }

    public function test_check_ins_can_be_matched_by_volunteer_email(): void
    {
        $this->importMinistries();
        $this->importVolunteer(['email' => 'ada@example.org']);

        VisitImporter::test()->import($this->visitRow(['volunteer_legacy_id' => '', 'volunteer_email' => 'ADA@example.org']))->assertImported();
        $this->assertSame(Volunteer::sole()->id, Visit::sole()->volunteer_id);
    }

    public function test_negative_legacy_ids_from_the_old_check_in_log_work(): void
    {
        $this->importMinistries();
        $this->importVolunteer();

        VisitImporter::test()->import($this->visitRow(['legacy_id' => -999996]))->assertImported();
        VisitImporter::test()->import($this->visitRow(['legacy_id' => -999996, 'comment' => 'again']))->assertImported();

        $this->assertSame(1, Visit::count());
        $this->assertSame(-999996, Visit::sole()->legacy_id);
    }

    public function test_import_button_runs_the_whole_flow_and_reports_back(): void
    {
        $this->importMinistries();
        $this->importVolunteer();

        $csv = "legacy_id,volunteer_legacy_id,ministry,checked_in_at,checked_out_at,auto_checkout,comment\n"
            ."-1,100,Food Pantry,2024-03-01 09:00:00,2024-03-01 11:00:00,0,\n"
            ."-2,100,computer,2024-03-02 09:00:00,2024-03-02 19:30:00,1,\n"
            ."-3,999,Food Pantry,2024-03-03 09:00:00,2024-03-03 10:00:00,0,\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('checkins.csv', $csv);

        $page = Livewire::test(ListVisits::class)
            ->mountAction('import')
            ->setActionData(['file' => $file])
            ->setActionData(['credit_auto_checkouts' => true])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(2, Visit::count());
        $this->assertSame(60, Visit::where('legacy_id', -2)->value('duration_minutes'));

        $import = \Filament\Actions\Imports\Models\Import::sole();
        $this->assertSame(3, $import->total_rows);
        $this->assertSame(2, $import->successful_rows);
        $this->assertSame(1, $import->getFailedRowsCount());
        $this->assertNotNull($import->completed_at);

        // Reported back (a pop-up here; with a queue worker, in the bell menu).
        $page->assertNotified();
        $this->assertSame('Imported 2 check-ins. 1 row failed: download them to see why.', VisitImporter::getCompletedNotificationBody($import));
    }
}
