<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccountLinkMail extends Mailable
{
    public function __construct(
        public User $user,
        public string $subjectLine,
        public string $intro,
        public string $buttonLabel,
        public string $url,
        public string $validity,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(html: 'emails.account-link', text: 'emails.account-link-text');
    }
}
