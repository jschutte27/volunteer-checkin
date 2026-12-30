<?php

namespace App\Filament\Resources\Visits\Pages;

use App\Filament\Concerns\RemembersRowsPerPage;
use App\Filament\Resources\Visits\VisitResource;
use App\Services\CheckInService;
use Filament\Actions\Action;
use App\Filament\Imports\VisitImporter;
use Filament\Actions\CreateAction;
use Filament\Actions\ImportAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListVisits extends ListRecords
{
    use RemembersRowsPerPage;

    protected static string $resource = VisitResource::class;

    public function getTabs(): array
    {
        return [
            'here' => Tab::make('Who is here')
                ->badge(fn () => VisitResource::getModel()::open()->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNull('checked_out_at')),
            'today' => Tab::make('Today')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('checked_in_at', '>=', now()->startOfDay())),
            'all' => Tab::make('All'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('autoCheckOut')
                ->label('Run auto check-out')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(fn () => 'Checks out everyone who has been here longer than '
                    .app(\App\Support\CheckInSettings::class)->autoCheckoutMinutes().' minutes.')
                ->action(function () {
                    $count = app(CheckInService::class)->autoCheckOut('admin:'.auth()->user()->email);
                    Notification::make()->title("Checked out {$count} visit(s)")->success()->send();
                }),
            ImportAction::make()->label('Import CSV')->importer(VisitImporter::class)->color('gray')
                ->chunkSize(250)
                ->modalDescription('Past check-ins. Import ministries and volunteers first: rows are matched to them by legacy ID (or volunteer email) and ministry name.'),
            CreateAction::make()->label('Add visit'),
        ];
    }
}
