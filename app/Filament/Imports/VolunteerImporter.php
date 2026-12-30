<?php

namespace App\Filament\Imports;

use App\Filament\Imports\Concerns\FindsMinistries;
use App\Models\Volunteer;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;

/**
 * Volunteers CSV: first_name, last_name (required for new volunteers), email,
 * cell_phone, home_phone, emergency_contact_name, emergency_contact_phone,
 * badge_code, comment, active, remote_login, default_ministry (name), legacy_id, id.
 *
 * Matches an existing volunteer by id, then legacy_id, then badge_code, then email, so the same
 * file can be imported again, or used to add emails to existing volunteers.
 * Blank cells never clear existing values. New volunteers count as approved.
 * The Volunteers list's Export CSV writes this same format, for edit-and-reimport.
 */
class VolunteerImporter extends Importer
{
    use FindsMinistries;

    protected static ?string $model = Volunteer::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('id')->label('ID (this app)')->integer()->rules(['nullable', 'integer'])->ignoreBlankState()
                ->fillRecordUsing(fn () => null),
            ImportColumn::make('legacy_id')->label('Legacy ID')->integer()->rules(['nullable', 'integer'])->ignoreBlankState(),
            ImportColumn::make('first_name')->requiredMappingForNewRecordsOnly()->rules(['required', 'max:100']),
            ImportColumn::make('last_name')->requiredMappingForNewRecordsOnly()->rules(['required', 'max:100']),
            ImportColumn::make('email')->rules(['nullable', 'email', 'max:255'])->ignoreBlankState(),
            ImportColumn::make('cell_phone')->rules(['nullable', 'max:50'])->ignoreBlankState(),
            ImportColumn::make('home_phone')->rules(['nullable', 'max:50'])->ignoreBlankState(),
            ImportColumn::make('emergency_contact_name')->rules(['nullable', 'max:255'])->ignoreBlankState(),
            ImportColumn::make('emergency_contact_phone')->rules(['nullable', 'max:50'])->ignoreBlankState(),
            ImportColumn::make('badge_code')->rules(['nullable', 'max:100'])->ignoreBlankState(),
            ImportColumn::make('comment')->rules(['nullable', 'max:2000'])->ignoreBlankState(),
            ImportColumn::make('active')->boolean()->rules(['nullable', 'boolean'])->ignoreBlankState(),
            ImportColumn::make('remote_login')->label('Allow remote sign-in')->boolean()->rules(['nullable', 'boolean'])->ignoreBlankState(),
            ImportColumn::make('default_ministry')->label('Default ministry (name)')->rules(['nullable', 'max:255'])->ignoreBlankState()
                // Unknown names are ignored: the default only orders the kiosk's suggestions.
                ->fillRecordUsing(function (Volunteer $record, ?string $state, Importer $importer): void {
                    if ($id = $importer->ministryIdFor($state)) {
                        $record->default_ministry_id = $id;
                    }
                }),
        ];
    }

    /**
     * Our CSV exports put an apostrophe before a value starting with = + - or @ (so a
     * spreadsheet doesn't run it as a formula, e.g. a phone number "+1 555…"). Take it off again.
     */
    public function remapData(): void
    {
        parent::remapData();

        foreach ($this->data as $key => $value) {
            if (is_string($value) && preg_match("/^'[=+\-@\t\r]/", $value)) {
                $this->data[$key] = substr($value, 1);
            }
        }
    }

    public function resolveRecord(): Volunteer
    {
        $data = $this->data;

        if (filled($data['id'] ?? null) && ($volunteer = Volunteer::find($data['id']))) {
            return $volunteer;
        }

        if (filled($data['legacy_id'] ?? null) && ($volunteer = Volunteer::where('legacy_id', $data['legacy_id'])->first())) {
            return $volunteer;
        }

        // Badge codes are unique, so a spreadsheet keyed by badge number updates the right people.
        if (filled($data['badge_code'] ?? null)
            && ($volunteer = Volunteer::where('badge_code', trim((string) $data['badge_code']))->first())) {
            return $volunteer;
        }

        if (filled($data['email'] ?? null)) {
            $matches = Volunteer::whereRaw('lower(email) = ?', [mb_strtolower(trim($data['email']))])->get();
            // A shared family email: also match on first name.
            $volunteer = $matches->count() === 1 ? $matches->first()
                : $matches->first(fn (Volunteer $v) => mb_strtolower($v->first_name) === mb_strtolower(trim((string) ($data['first_name'] ?? ''))));
            if ($volunteer) {
                return $volunteer;
            }
        }

        return new Volunteer;
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return ImportSummary::body($import, 'volunteer', 'volunteers');
    }
}
