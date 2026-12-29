<?php

namespace App\Filament\Widgets\Concerns;

/**
 * Report tables: on the Reports page (collapsible: true) each one sits in a
 * section that starts collapsed, so the page stays short. The using class sets
 * `protected string $view = 'filament.widgets.report-table'` and a HEADING constant.
 */
trait CollapsibleReport
{
    public bool $collapsible = false;

    /** The section shows the heading when collapsible; otherwise the table does. */
    protected function tableHeading(): ?string
    {
        return $this->collapsible ? null : static::HEADING;
    }
}
