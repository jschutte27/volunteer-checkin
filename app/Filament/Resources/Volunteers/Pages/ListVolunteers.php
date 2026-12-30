<?php

namespace App\Filament\Resources\Volunteers\Pages;

use App\Filament\Concerns\RemembersRowsPerPage;
use App\Filament\Resources\Volunteers\VolunteerResource;
use App\Filament\Imports\VolunteerImporter;
use App\Services\VolunteerExport;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Support\Icons\Heroicon;
use Filament\Actions\ImportAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListVolunteers extends ListRecords
{
    use RemembersRowsPerPage;

    protected static string $resource = VolunteerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->tooltip('The volunteers shown, with the current tab, filters and search. Edit the file and use Import CSV to update them.')
                ->action(fn () => app(VolunteerExport::class)->download(
                    $this->getFilteredSortedTableQuery(),
                    'volunteers-'.now()->format('Ymd-His').'.csv',
                )),
            ImportAction::make()->label('Import CSV')->importer(VolunteerImporter::class)->color('gray'),
            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        $pending = VolunteerResource::pendingCount();

        return [
            'all' => Tab::make('All'),
            'pending' => Tab::make('Waiting for approval')
                ->icon('heroicon-o-clock')
                ->badge($pending > 0 ? $pending : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->active()->pendingApproval()),
        ];
    }
}
