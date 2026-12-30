<?php

namespace App\Filament\Concerns;

/**
 * Tables remember the rows-per-page an admin picked, on their account, so the
 * choice survives signing out (Filament on its own keeps it for the session only).
 */
trait RemembersRowsPerPage
{
    public function updatedTableRecordsPerPage(): void
    {
        parent::updatedTableRecordsPerPage();

        auth()->user()?->setTableRowsPerPage(static::class, $this->getTableRecordsPerPage());
    }

    public function getDefaultTableRecordsPerPageSelectOption(): int|string
    {
        $saved = auth()->user()?->tableRowsPerPage(static::class);

        if ($saved !== null
            && ! session()->has($this->getTablePerPageSessionKey())
            && in_array($saved, $this->getTable()->getPaginationPageOptions(), true)) {
            return $saved;
        }

        return parent::getDefaultTableRecordsPerPageSelectOption();
    }
}
