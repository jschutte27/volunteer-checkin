<?php

namespace App\Filament\Imports;

use App\Filament\Imports\Concerns\FindsMinistries;
use App\Models\Visit;
use App\Models\Volunteer;
use App\Support\CheckInSettings;
use Carbon\CarbonImmutable;
use Filament\Actions\Imports\Exceptions\RowImportFailedException;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Filament\Forms\Components\Toggle;
use Throwable;

/**
 * Check-ins CSV (past visits): checked_in_at (required), checked_out_at,
 * volunteer_legacy_id or volunteer_email, ministry (name), auto_checkout,
 * comment, legacy_id.
 *
 * - Times are read in the app's timezone.
 * - Matches an existing visit by legacy_id, so re-importing updates it.
 * - A visit with no check-out (or one before the check-in) is closed like an
 *   auto check-out: check-in + the auto check-out credit.
 * - Rows flagged auto_checkout (the legacy app wrote ~10.5 hours for those)
 *   are credited the same way, unless that option is turned off.
 */
class VisitImporter extends Importer
{
    use FindsMinistries;

    protected static ?string $model = Visit::class;

    private ?int $creditMinutes = null;

    public static function getColumns(): array
    {
        $ignore = fn () => null; // handled in fillRecord()

        return [
            ImportColumn::make('legacy_id')->label('Legacy ID')->integer()->rules(['nullable', 'integer']),
            ImportColumn::make('volunteer_legacy_id')->label('Volunteer legacy ID')->integer()->rules(['nullable', 'integer'])
                ->fillRecordUsing($ignore),
            ImportColumn::make('volunteer_email')->label('Volunteer email')->rules(['nullable', 'email'])
                ->fillRecordUsing($ignore),
            ImportColumn::make('ministry')->label('Ministry (name)')->rules(['nullable', 'max:255'])
                ->fillRecordUsing($ignore),
            ImportColumn::make('checked_in_at')->requiredMapping()->rules(['required', 'date'])
                ->fillRecordUsing($ignore),
            ImportColumn::make('checked_out_at')->rules(['nullable', 'date'])
                ->fillRecordUsing($ignore),
            ImportColumn::make('auto_checkout')->label('Auto check-out (1/0)')->boolean()->rules(['nullable', 'boolean'])
                ->fillRecordUsing($ignore),
            ImportColumn::make('comment')->rules(['nullable', 'max:2000']),
        ];
    }

    public static function getOptionsFormComponents(): array
    {
        $credit = app(CheckInSettings::class)->autoCheckoutCreditMinutes();

        return [
            Toggle::make('credit_auto_checkouts')
                ->label("Count auto check-outs as {$credit} minutes")
                ->helperText('Rows marked auto_checkout (the old app recorded about 10.5 hours for those) get the auto check-out credit from Check-in settings instead.')
                ->default(true),
        ];
    }

    public function resolveRecord(): Visit
    {
        if (filled($this->data['legacy_id'] ?? null)
            && ($visit = Visit::where('legacy_id', $this->data['legacy_id'])->first())) {
            return $visit;
        }

        return new Visit;
    }

    public function fillRecord(): void
    {
        parent::fillRecord(); // legacy_id, comment

        $data = $this->data;
        $volunteer = $this->findVolunteer($data);

        $ministryId = null;
        if (filled($data['ministry'] ?? null)) {
            $ministryId = $this->ministryIdFor($data['ministry'])
                ?? throw new RowImportFailedException("No ministry named \"{$data['ministry']}\". Add it (or fix the name) and import this row again.");
        }

        $timezone = config('app.timezone');
        try {
            $in = CarbonImmutable::parse($data['checked_in_at'], $timezone);
            $out = filled($data['checked_out_at'] ?? null) ? CarbonImmutable::parse($data['checked_out_at'], $timezone) : null;
        } catch (Throwable) {
            throw new RowImportFailedException('Could not read the check-in or check-out time.');
        }

        if ($in->isFuture()) {
            throw new RowImportFailedException('The check-in time is in the future.');
        }

        $auto = (bool) ($data['auto_checkout'] ?? false);
        $creditAuto = (bool) ($this->options['credit_auto_checkouts'] ?? true);
        $method = $auto ? Visit::CHECKOUT_AUTO : Visit::CHECKOUT_IMPORT;

        if ($out === null || $out->lt($in) || ($auto && $creditAuto)) {
            $credited = $in->addMinutes($this->creditMinutes());
            $out = $credited->isFuture() ? CarbonImmutable::now($timezone) : $credited;
            $method = Visit::CHECKOUT_AUTO;
        }

        $this->record->forceFill([
            'volunteer_id' => $volunteer->id,
            'ministry_id' => $ministryId,
            'check_in_method' => Visit::CHECKIN_IMPORT,
            'checked_in_at' => $in,
            'checked_out_at' => $out,
            'checkout_method' => $method,
            'passed_screening' => true,
        ]);
    }

    /** Keep the volunteer's "last seen" and last ministry up to date. */
    protected function afterSave(): void
    {
        Volunteer::whereKey($this->record->volunteer_id)
            ->where(fn ($q) => $q->whereNull('last_checked_in_at')->orWhere('last_checked_in_at', '<', $this->record->checked_in_at))
            ->update([
                'last_checked_in_at' => $this->record->checked_in_at,
                'last_ministry_id' => $this->record->ministry_id,
            ]);
    }

    private function findVolunteer(array $data): Volunteer
    {
        if (filled($data['volunteer_legacy_id'] ?? null)) {
            return Volunteer::where('legacy_id', $data['volunteer_legacy_id'])->first()
                ?? throw new RowImportFailedException("No volunteer with legacy ID {$data['volunteer_legacy_id']}. Import volunteers first.");
        }

        if (filled($data['volunteer_email'] ?? null)) {
            $matches = Volunteer::whereRaw('lower(email) = ?', [mb_strtolower(trim($data['volunteer_email']))])->limit(2)->get();

            return match ($matches->count()) {
                1 => $matches->first(),
                0 => throw new RowImportFailedException("No volunteer with email {$data['volunteer_email']}."),
                default => throw new RowImportFailedException("Several volunteers share {$data['volunteer_email']}: use volunteer_legacy_id instead."),
            };
        }

        throw new RowImportFailedException('Each row needs volunteer_legacy_id or volunteer_email.');
    }

    private function creditMinutes(): int
    {
        return $this->creditMinutes ??= app(CheckInSettings::class)->autoCheckoutCreditMinutes();
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return ImportSummary::body($import, 'check-in', 'check-ins');
    }
}
