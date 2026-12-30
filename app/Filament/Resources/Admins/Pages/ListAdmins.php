<?php

namespace App\Filament\Resources\Admins\Pages;

use App\Filament\Concerns\RemembersRowsPerPage;
use App\Filament\Resources\Admins\AdminResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAdmins extends ListRecords
{
    use RemembersRowsPerPage;

    protected static string $resource = AdminResource::class;

    public function mount(): void
    {
        parent::mount();

        // Make sure the configured owners show up (and can set their own emails).
        foreach (config('checkin.admin_emails') as $email) {
            User::firstOrCreate(['email' => $email], ['name' => $email, 'is_admin' => true])
                ->forceFill(['is_admin' => true])->save();
        }
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add admin')];
    }
}
