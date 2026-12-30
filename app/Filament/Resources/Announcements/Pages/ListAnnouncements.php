<?php

namespace App\Filament\Resources\Announcements\Pages;

use App\Filament\Concerns\RemembersRowsPerPage;
use App\Filament\Resources\Announcements\AnnouncementResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAnnouncements extends ListRecords
{
    use RemembersRowsPerPage;

    protected static string $resource = AnnouncementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
