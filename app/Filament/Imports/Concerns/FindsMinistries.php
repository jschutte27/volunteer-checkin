<?php

namespace App\Filament\Imports\Concerns;

use App\Models\Ministry;

/** Ministry lookup by name for importers: case-insensitive, also singular/plural ("computer" -> "Computers"). */
trait FindsMinistries
{
    /** @var array<string, int|null> per import chunk */
    private array $ministryIds = [];

    public function ministryIdFor(?string $name): ?int
    {
        $key = mb_strtolower(trim((string) $name));
        if ($key === '') {
            return null;
        }

        if (! array_key_exists($key, $this->ministryIds)) {
            $candidates = array_unique([$key, $key.'s', rtrim($key, 's')]);
            $this->ministryIds[$key] = Ministry::query()
                ->whereIn(\Illuminate\Support\Facades\DB::raw('lower(name)'), $candidates)
                ->orderByRaw('lower(name) = ? desc', [$key])
                ->value('id');
        }

        return $this->ministryIds[$key];
    }
}
