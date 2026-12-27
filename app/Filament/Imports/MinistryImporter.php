<?php

namespace App\Filament\Imports;

use App\Models\Ministry;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;

/**
 * Ministries CSV: name (required), category, active, legacy_id.
 * Matches existing ministries by legacy_id, then by name, so re-importing updates them.
 */
class MinistryImporter extends Importer
{
    protected static ?string $model = Ministry::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('legacy_id')->label('Legacy ID')->integer()->rules(['nullable', 'integer'])->ignoreBlankState(),
            ImportColumn::make('name')->requiredMapping()->rules(['required', 'max:255']),
            ImportColumn::make('category')->rules(['nullable', 'max:255'])->ignoreBlankState(),
            ImportColumn::make('active')->boolean()->rules(['nullable', 'boolean'])->ignoreBlankState(),
        ];
    }

    public function resolveRecord(): Ministry
    {
        if (filled($this->data['legacy_id'] ?? null)
            && ($ministry = Ministry::where('legacy_id', $this->data['legacy_id'])->first())) {
            return $ministry;
        }

        return Ministry::whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $this->data['name']))])->first()
            ?? new Ministry;
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return ImportSummary::body($import, 'ministry', 'ministries');
    }
}
