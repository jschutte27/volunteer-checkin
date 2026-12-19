<?php

namespace App\Notifications;

use App\Filament\Resources\Volunteers\VolunteerResource;
use App\Models\Volunteer;
use App\Support\Branding;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VolunteerSignedUp extends Notification
{
    public function __construct(public Volunteer $volunteer, public bool $needsApproval) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $v = $this->volunteer;
        $title = app(Branding::class)->title();

        $mail = (new MailMessage)
            ->subject("New volunteer sign-up: {$v->first_name} {$v->last_name}")
            ->greeting('New volunteer sign-up')
            ->line("{$v->first_name} {$v->last_name} signed up on a {$title} kiosk.")
            ->line('Email: '.($v->email ?: 'not given'))
            ->line('Phone: '.($v->cell_phone ?: 'not given'));

        if ($this->needsApproval) {
            $mail->line('They can check in once. Approve them before their next visit.');
        }

        return $mail
            ->action('Open volunteer', VolunteerResource::getUrl('view', ['record' => $v], panel: 'admin'))
            ->line('You can turn these emails off under Settings -> Admins.');
    }
}
