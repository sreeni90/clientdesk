<?php

namespace App\Mail;

use App\Models\Activity;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PortalMessageMail extends Mailable
{
    use Queueable;

    public function __construct(public Activity $activity) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->activity->contact->name.' sent a message in the customer portal');
    }

    public function content(): Content
    {
        $contact = $this->activity->contact;

        return new Content(
            text: 'mail.portal-message-text',
            with: [
                'contactName' => $contact->name,
                'workspaceName' => $contact->workspace->name,
                'message' => $this->activity->note,
                'url' => route('contacts.show', [$contact->workspace->slug, $contact->getKey()]),
            ],
        );
    }
}
