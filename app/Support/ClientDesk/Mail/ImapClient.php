<?php

namespace App\Support\ClientDesk\Mail;

/**
 * A small IMAP4rev1 client in plain PHP, so email sync needs no imap
 * extension (it left PHP core in 8.4). It reads only: the folder is opened
 * with EXAMINE and messages are fetched with BODY.PEEK, so nothing is marked
 * read, moved or deleted.
 */
class ImapClient implements MailboxClient
{
    /** Hard cap on one literal, whatever size the server announced earlier. */
    private const MAX_LITERAL = 12 * 1024 * 1024;

    /** @var resource|null */
    private $stream = null;

    private int $tag = 0;

    /** @var list<string> Literal arguments waiting to be sent with the next command. */
    private array $literals = [];

    public function __construct(private string $host, private int $port, private string $security, private int $timeout = 20)
    {
        $scheme = $this->security === 'ssl' ? 'ssl' : 'tcp';
        $context = stream_context_create(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'SNI_enabled' => true,
            'peer_name' => $this->host,
        ]]);

        $errno = 0;
        $error = '';
        $stream = @stream_socket_client("{$scheme}://{$this->host}:{$this->port}", $errno, $error, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        if (! $stream) {
            throw new MailSyncException($scheme === 'ssl' && $errno === 0 ? 'tls_failed' : 'connect_failed');
        }
        $this->stream = $stream;
        stream_set_timeout($this->stream, $this->timeout);

        $greeting = $this->readLine();
        if (! str_starts_with($greeting, '* OK') && ! str_starts_with($greeting, '* PREAUTH')) {
            $this->close();
            throw new MailSyncException('protocol');
        }

        if ($this->security === 'starttls') {
            [$status] = $this->command('STARTTLS');
            if ($status !== 'OK' || ! @stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                $this->close();
                throw new MailSyncException('tls_failed');
            }
        }
    }

    public function login(string $username, string $password): void
    {
        [$status] = $this->command('LOGIN '.$this->astring($username).' '.$this->astring($password));
        if ($status !== 'OK') {
            throw new MailSyncException('login_failed');
        }
    }

    public function open(string $folder): array
    {
        [$status, $untagged] = $this->command('EXAMINE '.$this->astring($folder));
        if ($status !== 'OK') {
            throw new MailSyncException('folder_missing');
        }

        $state = ['uidvalidity' => 0, 'uidnext' => 0, 'exists' => 0];
        foreach ($untagged as $response) {
            if (preg_match('/\[UIDVALIDITY (\d+)\]/i', $response['line'], $m)) {
                $state['uidvalidity'] = (int) $m[1];
            }
            if (preg_match('/\[UIDNEXT (\d+)\]/i', $response['line'], $m)) {
                $state['uidnext'] = (int) $m[1];
            }
            if (preg_match('/^\* (\d+) EXISTS/i', $response['line'], $m)) {
                $state['exists'] = (int) $m[1];
            }
        }

        return $state;
    }

    public function uidsAfter(int $uid): array
    {
        [$status, $untagged] = $this->command('UID SEARCH UID '.($uid + 1).':*');
        if ($status !== 'OK') {
            throw new MailSyncException('protocol');
        }

        $uids = [];
        foreach ($untagged as $response) {
            if (preg_match('/^\* SEARCH((?: \d+)*)\s*$/i', $response['line'], $m)) {
                foreach (preg_split('/\s+/', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY) as $found) {
                    // "n:*" always includes the last message, even when it is below n.
                    if ((int) $found > $uid) {
                        $uids[] = (int) $found;
                    }
                }
            }
        }
        sort($uids);

        return array_values(array_unique($uids));
    }

    public function size(int $uid): int
    {
        foreach ($this->fetchItems($uid, '(UID RFC822.SIZE)') as $response) {
            if (preg_match('/RFC822\.SIZE (\d+)/i', $response['line'], $m)) {
                return (int) $m[1];
            }
        }

        throw new MailSyncException('protocol');
    }

    public function fetch(int $uid): string
    {
        return $this->literalFrom($uid, '(UID BODY.PEEK[])');
    }

    public function fetchHeader(int $uid): string
    {
        return $this->literalFrom($uid, '(UID BODY.PEEK[HEADER])');
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            try {
                $this->write('A'.str_pad((string) ++$this->tag, 4, '0', STR_PAD_LEFT)." LOGOUT\r\n");
            } catch (\Throwable) {
                // The connection is going away either way.
            }
            @fclose($this->stream);
        }
        $this->stream = null;
    }

    public function __destruct()
    {
        $this->close();
    }

    private function literalFrom(int $uid, string $items): string
    {
        $withLiteral = array_values(array_filter($this->fetchItems($uid, $items), fn ($r) => $r['literals'] !== []));
        foreach ($withLiteral as $response) {
            if (preg_match('/\bUID '.$uid.'\b/i', $response['line'])) {
                return $response['literals'][0];
            }
        }
        if ($withLiteral !== []) {
            return $withLiteral[0]['literals'][0];
        }

        throw new MailSyncException('protocol');
    }

    /** @return list<array{line: string, literals: list<string>}> */
    private function fetchItems(int $uid, string $items): array
    {
        [$status, $untagged] = $this->command('UID FETCH '.$uid.' '.$items);
        if ($status !== 'OK') {
            throw new MailSyncException('protocol');
        }

        return array_values(array_filter($untagged, fn ($r) => preg_match('/^\* \d+ FETCH/i', $r['line'])));
    }

    /**
     * Sends one command and reads to its tagged reply.
     *
     * @return array{0: string, 1: list<array{line: string, literals: list<string>}>}
     */
    private function command(string $command): array
    {
        if (! is_resource($this->stream)) {
            throw new MailSyncException('connect_failed');
        }

        $tag = 'A'.str_pad((string) ++$this->tag, 4, '0', STR_PAD_LEFT);
        $this->sendWithLiterals($tag.' '.$command);

        $untagged = [];
        while (true) {
            [$line, $literals] = $this->readResponse();
            if (str_starts_with($line, $tag.' ')) {
                $status = strtoupper(strtok(substr($line, strlen($tag) + 1), ' ') ?: '');

                return [$status, $untagged];
            }
            if (str_starts_with($line, '* BYE')) {
                throw new MailSyncException('protocol');
            }
            if (str_starts_with($line, '*')) {
                $untagged[] = ['line' => $line, 'literals' => $literals];
            }
        }
    }

    /** Sends a command whose arguments may hold literals, waiting for "+" before each one. */
    private function sendWithLiterals(string $command): void
    {
        $parts = preg_split('/\x00LIT(\d+)\x00/', $command, -1, PREG_SPLIT_DELIM_CAPTURE);
        $literals = $this->literals;
        $this->literals = [];
        $buffer = '';
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                $value = $literals[(int) $part];
                $this->write($buffer.'{'.strlen($value)."}\r\n");
                $buffer = '';
                if (! str_starts_with($this->readLine(), '+')) {
                    throw new MailSyncException('protocol');
                }
                $buffer = $value;

                continue;
            }
            $buffer .= $part;
        }
        $this->write($buffer."\r\n");
    }

    /** One server response: its text with any literals read out separately. */
    private function readResponse(): array
    {
        $line = '';
        $literals = [];
        while (true) {
            $chunk = $this->readLine();
            if (preg_match('/\{(\d+)\}$/', $chunk, $m)) {
                $length = (int) $m[1];
                if ($length > self::MAX_LITERAL) {
                    throw new MailSyncException('protocol');
                }
                $line .= substr($chunk, 0, -strlen($m[0])).'{}';
                $literals[] = $this->readBytes($length);

                continue;
            }

            return [$line.$chunk, $literals];
        }
    }

    private function readLine(): string
    {
        $line = fgets($this->stream, 1024 * 1024);
        if ($line === false) {
            throw new MailSyncException(stream_get_meta_data($this->stream)['timed_out'] ?? false ? 'timeout' : 'connect_failed');
        }

        return rtrim($line, "\r\n");
    }

    private function readBytes(int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($this->stream, min(65536, $length - strlen($data)));
            if ($chunk === false || $chunk === '') {
                throw new MailSyncException(stream_get_meta_data($this->stream)['timed_out'] ?? false ? 'timeout' : 'connect_failed');
            }
            $data .= $chunk;
        }

        return $data;
    }

    private function write(string $data): void
    {
        $written = 0;
        while ($written < strlen($data)) {
            $n = @fwrite($this->stream, substr($data, $written));
            if ($n === false || $n === 0) {
                throw new MailSyncException('connect_failed');
            }
            $written += $n;
        }
    }

    /** A quoted string when it is plain ASCII, otherwise a literal. */
    private function astring(string $value): string
    {
        if (preg_match('/^[\x20-\x7e]*$/', $value)) {
            return '"'.addcslashes($value, '"\\').'"';
        }

        $this->literals[] = $value;

        return "\x00LIT".(count($this->literals) - 1)."\x00";
    }
}
