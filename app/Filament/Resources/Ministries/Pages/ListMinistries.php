<?php

namespace App\Filament\Resources\Ministries\Pages;

use App\Filament\Concerns\RemembersRowsPerPage;
use App\Filament\Resources\Ministries\MinistryResource;
use App\Filament\Imports\MinistryImporter;
use Filament\Actions\CreateAction;
use Filament\Actions\ImportAction;
use Filament\Resources\Pages\ListRecords;

class ListMinistries extends ListRecords
{
    use RemembersRowsPerPage;

    protected static string $resource = MinistryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportAction::make()->label('Import CSV')->importer(MinistryImporter::class)->color('gray'),
            CreateAction::make(),
        ];
    }
}
