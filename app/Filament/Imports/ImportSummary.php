<?php

namespace App\Filament\Imports;

use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Number;

final class ImportSummary
{
    public static function body(Import $import, string $singular, string $plural): string
    {
        $ok = $import->successful_rows;
        $body = 'Imported '.Number::format($ok).' '.($ok === 1 ? $singular : $plural).'.';

        if ($failed = $import->getFailedRowsCount()) {
            $body .= ' '.Number::format($failed).' '.($failed === 1 ? 'row' : 'rows').' failed: download them to see why.';
        }

        return $body;
    }
}
