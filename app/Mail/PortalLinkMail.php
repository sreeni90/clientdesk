<?php

namespace App\Mail;

use App\Models\PortalLink;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PortalLinkMail extends Mailable
{
    use Queueable;

    public function __construct(public PortalLink $link, private string $token) {}

    public function envelope(): Envelope
    {
        $name = $this->link->access->workspace->name;

        return new Envelope(subject: $this->link->purpose === 'invite'
            ? 'Your customer portal with '.$name
            : 'Your sign-in link for '.$name);
    }

    public function content(): Content
    {
        $workspace = $this->link->access->workspace;

        return new Content(
            text: 'mail.portal-link-text',
            with: [
                'invite' => $this->link->purpose === 'invite',
                'workspaceName' => $workspace->name,
                'contactName' => $this->link->access->contact->name,
                'url' => route('portal.token', ['ws' => $workspace->slug, 'token' => $this->token]),
                'portalUrl' => route('portal.show', $workspace->slug),
                'minutes' => (int) config('clientdesk.portal.link_minutes'),
            ],
        );
    }
}
