<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Gebundelde melding: alle openstaande regels voor één lid en één wedstrijd. */
class FixtureUpdateMail extends Mailable
{
    /** @param list<string> $lines */
    public function __construct(
        public User $user,
        public string $title,
        public string $subtitle,
        public array $lines,
        public string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Padel: '.$this->title);
    }

    public function content(): Content
    {
        return new Content(html: 'emails.fixture-update', text: 'emails.fixture-update-text');
    }
}
