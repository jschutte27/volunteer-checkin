<?php

namespace App\Filament\Resources\Admins\Pages;

use App\Filament\Resources\Admins\AdminResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAdmin extends EditRecord
{
    protected static string $resource = AdminResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label('Remove admin')
                ->visible(fn (User $record) => AdminResource::canDelete($record))
                ->modalDescription('They will lose access to the admin panel right away.')
                ->using(fn (User $record) => $record->update(['is_admin' => false, 'notify_signups' => false])),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
