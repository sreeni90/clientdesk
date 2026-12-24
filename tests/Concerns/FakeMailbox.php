<?php

namespace Tests\Concerns;

use App\Support\ClientDesk\Mail\MailboxClient;
use App\Support\ClientDesk\Mail\MailSyncException;

/** An in-memory IMAP folder for email sync tests. */
class FakeMailbox implements MailboxClient
{
    /** @var array<int, string> */
    public array $messages = [];

    public int $uidvalidity = 1;

    public ?string $failWith = null;

    public int $connections = 0;

    public int $fetches = 0;

    public int $headerFetches = 0;

    public function add(string $raw, ?int $uid = null): int
    {
        $uid ??= ($this->messages ? max(array_keys($this->messages)) : 0) + 1;
        $this->messages[$uid] = $raw;
        ksort($this->messages);

        return $uid;
    }

    public function open(string $folder): array
    {
        if ($folder !== 'INBOX') {
            throw new MailSyncException('folder_missing');
        }

        return ['uidvalidity' => $this->uidvalidity, 'uidnext' => ($this->messages ? max(array_keys($this->messages)) : 0) + 1, 'exists' => count($this->messages)];
    }

    public function uidsAfter(int $uid): array
    {
        return array_values(array_filter(array_keys($this->messages), fn ($u) => $u > $uid));
    }

    public function size(int $uid): int
    {
        return strlen($this->messages[$uid]);
    }

    public function fetch(int $uid): string
    {
        $this->fetches++;

        return $this->messages[$uid];
    }

    public function fetchHeader(int $uid): string
    {
        $this->headerFetches++;

        return explode("\r\n\r\n", $this->messages[$uid], 2)[0]."\r\n\r\n";
    }

    public function close(): void {}
}
