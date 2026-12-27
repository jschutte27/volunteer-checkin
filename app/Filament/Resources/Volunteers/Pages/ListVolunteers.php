<?php

namespace App\Filament\Resources\Volunteers\Pages;

use App\Filament\Resources\Volunteers\VolunteerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListVolunteers extends ListRecords
{
    protected static string $resource = VolunteerResource::class;

    protected function getHeaderActions(): array
    {
        return [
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
