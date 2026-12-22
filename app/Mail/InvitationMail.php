<?php

namespace App\Mail;

use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvitationMail extends Mailable
{
    use Queueable;

    public function __construct(public Invitation $invitation, private string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You are invited to join '.$this->invitation->workspace->name);
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.invitation-text',
            with: [
                'workspaceName' => $this->invitation->workspace->name,
                'role' => $this->invitation->role,
                'url' => route('invitations.show', ['token' => $this->token]),
                'expiresAt' => $this->invitation->expires_at,
            ],
        );
    }
}
