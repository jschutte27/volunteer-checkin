<?php

namespace App\Filament\Resources\Volunteers\Pages;

use App\Filament\Resources\Volunteers\VolunteerResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditVolunteer extends EditRecord
{
    protected static string $resource = VolunteerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make()
                ->hidden(fn () => $this->record->placeholder)
                ->modalDescription(fn () => $this->record->visits()->exists()
                    ? 'Their check-ins are kept under "'.\App\Models\Volunteer::DELETED_NAME.'", so the hours stay in reports, but no longer show who served.'
                    : 'They have no check-ins.'),
        ];
    }
}
