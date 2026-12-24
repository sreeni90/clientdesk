<?php

namespace Tests\Concerns;

use App\Models\MailAccount;
use App\Models\Workspace;
use App\Support\ClientDesk\Mail\MailboxClient;
use App\Support\ClientDesk\Mail\MailboxConnector;
use App\Support\ClientDesk\Mail\MailSyncException;

/** An in-memory mailbox in place of an IMAP server. Every address here is made up. */
trait FakesMailbox
{
    protected FakeMailbox $mailbox;

    protected function fakeMailbox(): FakeMailbox
    {
        $this->mailbox = new FakeMailbox;
        $box = $this->mailbox;
        $this->app->instance(MailboxConnector::class, new class($box) extends MailboxConnector
        {
            public function __construct(private FakeMailbox $box) {}

            public function connect(MailAccount $account): MailboxClient
            {
                if ($this->box->failWith) {
                    throw new MailSyncException($this->box->failWith);
                }
                $this->box->connections++;

                return $this->box;
            }
        });

        return $box;
    }

    protected function mailAccount(Workspace $workspace, array $attributes = []): MailAccount
    {
        $account = new MailAccount;
        $account->forceFill(array_merge([
            'enabled' => true,
            'host' => 'imap.example.com',
            'port' => 993,
            'security' => 'ssl',
            'username' => 'sales@example.com',
            'password_encrypted' => 'app-password-1',
            'folder' => 'INBOX',
            'retention_days' => 365,
        ], $attributes));
        $account->workspace_id = $workspace->getKey();
        $account->save();

        return $account;
    }

    protected function email(string $from, string $to, string $subject, string $body, array $extra = []): string
    {
        $headers = array_merge([
            'From' => $from,
            'To' => $to,
            'Subject' => $subject,
            'Date' => 'Mon, 21 Dec 2026 10:15:00 +0000',
            'Message-ID' => '<'.md5($from.$to.$subject.$body).'@mail.example.com>',
            'Content-Type' => 'text/plain; charset=utf-8',
        ], $extra);
        $lines = [];
        foreach ($headers as $name => $value) {
            if ($value !== null) {
                $lines[] = $name.': '.$value;
            }
        }

        return implode("\r\n", $lines)."\r\n\r\n".$body;
    }
}
