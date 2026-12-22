<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SmtpTestMail extends Mailable
{
    use Queueable;

    public function envelope(): Envelope
    {
        return new Envelope(subject: config('app.name').' email test');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.smtp-test-text', with: ['appName' => config('app.name'), 'appUrl' => config('app.url')]);
    }
}
