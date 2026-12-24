<?php

namespace App\Support\ClientDesk\Mail;

/** The few mailbox reads email sync needs. Every read leaves messages unread and in place. */
interface MailboxClient
{
    /** Opens the folder read-only. @return array{uidvalidity: int, uidnext: int, exists: int} */
    public function open(string $folder): array;

    /** UIDs above $uid, lowest first. @return list<int> */
    public function uidsAfter(int $uid): array;

    public function size(int $uid): int;

    /** The whole message as sent (headers and body). */
    public function fetch(int $uid): string;

    /** Only the message headers, for messages too large to copy. */
    public function fetchHeader(int $uid): string;

    public function close(): void;
}
