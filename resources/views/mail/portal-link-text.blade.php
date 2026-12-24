Hello {!! $contactName !!},

@if ($invite)
{!! $workspaceName !!} has set up a customer portal for you. There you can see the work you have with them and send them messages.

@endif
Open this link to sign in. It works once and expires in {{ $minutes }} minutes.

{!! $url !!}

Next time, ask for a new link at:
{!! $portalUrl !!}

You get these emails because you agreed to use the portal. To stop them, choose "Close my portal access" in the portal or tell your contact at {!! $workspaceName !!}. If you did not ask for this email, you can ignore it.
