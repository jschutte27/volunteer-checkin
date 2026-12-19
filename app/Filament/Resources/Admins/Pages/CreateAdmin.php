<?php

namespace App\Filament\Resources\Admins\Pages;

use App\Filament\Resources\Admins\AdminResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateAdmin extends CreateRecord
{
    protected static string $resource = AdminResource::class;

    protected static ?string $title = 'Add admin';

    /** A former admin (or a past login) is promoted again rather than duplicated. */
    protected function handleRecordCreation(array $data): Model
    {
        $email = strtolower(trim($data['email']));
        $user = User::whereRaw('lower(email) = ?', [$email])->first() ?? new User(['email' => $email]);

        $user->fill([
            'name' => filled($data['name'] ?? null) ? $data['name'] : ($user->name ?: $email),
            'notify_signups' => (bool) ($data['notify_signups'] ?? true),
            'is_admin' => true,
            'added_by' => Auth::id(),
        ])->save();

        return $user;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
