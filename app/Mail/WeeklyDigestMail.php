<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class WeeklyDigestMail extends Mailable
{
    /** @param list<array<string,mixed>> $sections */
    public function __construct(public string $workspaceName, public array $sections, public string $appUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Laporan Mingguan Instagram · '.$this->workspaceName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.weekly-digest');
    }
}
