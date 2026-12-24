<?php

namespace App\Support\ClientDesk\Mail;

use App\Models\MailAccount;

/** Opens a signed-in IMAP connection for a mail account. Tests bind a stand-in. */
class MailboxConnector
{
    public function connect(MailAccount $account): MailboxClient
    {
        HostGuard::check($account->host);

        $client = new ImapClient($account->host, $account->port, $account->security, (int) config('clientdesk.mail_sync.timeout_seconds'));
        try {
            $client->login($account->username, (string) $account->password_encrypted);
        } catch (\Throwable $e) {
            $client->close();
            throw $e;
        }

        return $client;
    }
}
