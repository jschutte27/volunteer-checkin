<?php

namespace App\Mail;

use App\Support\Branding;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class VolunteerSignInCode extends Mailable
{
    public function __construct(public string $code, public int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->code} is your ".app(Branding::class)->title().' sign-in code');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.volunteer-sign-in-code', with: [
            'title' => app(Branding::class)->title(),
        ]);
    }
}
