<?php

namespace App\Services;

use App\Models\Volunteer;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Volunteers as CSV, in the volunteers import format: edit the file in a
 * spreadsheet and import it again to update the same people (matched by id).
 */
class VolunteerExport
{
    /** Column => how to read it from a volunteer. Headers match the importer's column names. */
    public static function columns(): array
    {
        return [
            'id' => fn (Volunteer $v) => $v->id,
            'first_name' => fn (Volunteer $v) => $v->first_name,
            'last_name' => fn (Volunteer $v) => $v->last_name,
            'email' => fn (Volunteer $v) => $v->email,
            'cell_phone' => fn (Volunteer $v) => $v->cell_phone,
            'home_phone' => fn (Volunteer $v) => $v->home_phone,
            'emergency_contact_name' => fn (Volunteer $v) => $v->emergency_contact_name,
            'emergency_contact_phone' => fn (Volunteer $v) => $v->emergency_contact_phone,
            'badge_code' => fn (Volunteer $v) => $v->badge_code,
            'default_ministry' => fn (Volunteer $v) => $v->defaultMinistry?->name,
            'active' => fn (Volunteer $v) => $v->active ? 1 : 0,
            'remote_login' => fn (Volunteer $v) => $v->remote_login ? 1 : 0,
            'comment' => fn (Volunteer $v) => $v->comment,
            'legacy_id' => fn (Volunteer $v) => $v->legacy_id,
        ];
    }

    public function download(Builder $query, string $filename): StreamedResponse
    {
        $columns = self::columns();
        // The "Deleted volunteer" record isn't a person; leave it out.
        $query = $query->clone()->where('volunteers.placeholder', false)->with('defaultMinistry:id,name');

        return response()->streamDownload(function () use ($query, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8
            fputcsv($out, array_keys($columns), escape: '');
            foreach ($query->lazy(500) as $volunteer) {
                fputcsv($out, array_map(fn ($read) => ReportService::safeCell($read($volunteer)), array_values($columns)), escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
