<?php

namespace App\Support\ClientDesk\Mail;

use RuntimeException;

/** A sync failure with a short code that is safe to store and show. */
class MailSyncException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message = '')
    {
        parent::__construct($message ?: $reason);
    }

    /** Words for the settings page. Server replies are never shown, as they may echo credentials. */
    public static function describe(?string $reason): string
    {
        return match ($reason) {
            'host_not_found' => 'The mail server name could not be found.',
            'private_host' => 'The mail server is on a private or local network address. The installation operator can allow this with CLIENTDESK_MAIL_SYNC_ALLOW_PRIVATE_HOSTS.',
            'connect_failed' => 'Could not connect to the mail server. Check the server name and port.',
            'tls_failed' => 'The secure connection failed. Check the security setting and the server certificate.',
            'login_failed' => 'The mail server refused the username or password. Some providers need an app password.',
            'folder_missing' => 'The folder was not found on the mail server.',
            'timeout' => 'The mail server took too long to answer.',
            'protocol' => 'The mail server sent an answer ClientDesk could not read.',
            'disabled' => 'Email sync is switched off for this installation.',
            null, '' => '',
            default => 'The last sync failed ('.$reason.').',
        };
    }
}
