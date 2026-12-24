<?php

namespace App\Support\ClientDesk\Mail;

use Carbon\CarbonImmutable;

/**
 * Reads the parts of an email that sync needs: the addresses, subject, date,
 * Message-ID and a plain-text body. Attachments are skipped and never kept.
 */
class EmailMessage
{
    private const MAX_DEPTH = 8;

    private const MAX_PARTS = 100;

    /** @param array<string, list<string>> $headers */
    private function __construct(private array $headers, private string $body) {}

    public static function parse(string $raw): self
    {
        [$headers, $body] = self::split($raw);

        return new self($headers, $body);
    }

    public function messageId(): ?string
    {
        $id = trim((string) ($this->headers['message-id'][0] ?? ''), " \t<>");

        return $id === '' ? null : mb_strtolower($id);
    }

    public function subject(): string
    {
        $subject = trim(preg_replace('/\s+/u', ' ', self::decodeHeader($this->headers['subject'][0] ?? '')) ?? '');

        return $subject === '' ? '(no subject)' : mb_substr($subject, 0, 250);
    }

    public function date(): ?CarbonImmutable
    {
        $value = $this->headers['date'][0] ?? null;
        $time = $value ? strtotime(preg_replace('/\s*\([^)]*\)\s*$/', '', $value)) : false;

        return $time ? CarbonImmutable::createFromTimestamp($time, 'UTC') : null;
    }

    public function from(): ?string
    {
        return $this->addresses('from')[0] ?? null;
    }

    /** @return list<string> lowercased addresses from the To and Cc headers */
    public function recipients(): array
    {
        return array_values(array_unique([...$this->addresses('to'), ...$this->addresses('cc')]));
    }

    /** @return list<string> */
    public function addresses(string $header): array
    {
        $found = [];
        foreach ($this->headers[$header] ?? [] as $value) {
            foreach (self::splitAddressList(self::decodeHeader($value)) as $segment) {
                // "Name <address>" takes the address in brackets; anything in the name is ignored.
                if (preg_match('/<\s*([^<>\s]+@[^<>\s]+)\s*>/', $segment, $m)) {
                    $address = $m[1];
                } elseif (preg_match('/([^\s"<>(),;:]+@[^\s"<>(),;:]+)/', $segment, $m)) {
                    $address = $m[1];
                } else {
                    continue;
                }
                $address = mb_strtolower(trim($address, " .'\t"));
                if (filter_var($address, FILTER_VALIDATE_EMAIL) || preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/u', $address)) {
                    $found[] = $address;
                }
            }
        }

        return array_values(array_unique($found));
    }

    /** The readable text of the message, from its first text part. */
    public function text(): string
    {
        $parts = 0;
        $plain = null;
        $html = null;
        $this->walk($this->headers, $this->body, 0, $parts, $plain, $html);

        if ($plain !== null && trim($plain) !== '') {
            return self::normalize($plain);
        }

        return $html !== null ? self::normalize(self::htmlToText($html)) : '';
    }

    /**
     * A short excerpt for the timeline: quoted replies, forwarded history and
     * signatures removed, then cut to $limit characters.
     */
    public function excerpt(int $limit): string
    {
        $lines = [];
        foreach (explode("\n", $this->text()) as $line) {
            $trimmed = trim($line);
            if ($line === '-- ' || $line === '--') {
                break; // signature
            }
            if (preg_match('/^(On .{4,200} wrote:|-{3,} ?(Original|Forwarded) Message ?-{3,}|_{10,})$/i', $trimmed)) {
                break; // the quoted history below a reply
            }
            if (str_starts_with($trimmed, '>')) {
                continue;
            }
            $lines[] = rtrim($line);
        }
        $text = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)) ?? '');

        return mb_strlen($text) > $limit ? rtrim(mb_substr($text, 0, $limit - 1)).'…' : $text;
    }

    /** @param array<string, list<string>> $headers */
    private function walk(array $headers, string $body, int $depth, int &$parts, ?string &$plain, ?string &$html): void
    {
        if ($depth > self::MAX_DEPTH || ++$parts > self::MAX_PARTS || ($plain !== null && $html !== null)) {
            return;
        }

        [$type, $params] = self::contentType($headers['content-type'][0] ?? 'text/plain');
        $disposition = strtolower(trim(strtok($headers['content-disposition'][0] ?? '', ';') ?: ''));

        if (str_starts_with($type, 'multipart/') && ! empty($params['boundary'])) {
            foreach (self::multipart($body, $params['boundary']) as $part) {
                [$h, $b] = self::split($part);
                $this->walk($h, $b, $depth + 1, $parts, $plain, $html);
            }

            return;
        }

        if ($disposition === 'attachment') {
            return;
        }

        if ($type === 'message/rfc822') {
            return; // a forwarded message is the sender's attachment, not their words
        }

        if ($type !== 'text/plain' && $type !== 'text/html') {
            return;
        }

        $text = self::toUtf8(self::decodeBody($body, $headers['content-transfer-encoding'][0] ?? ''), $params['charset'] ?? 'us-ascii');
        if ($type === 'text/plain' && $plain === null) {
            $plain = $text;
        } elseif ($type === 'text/html' && $html === null) {
            $html = $text;
        }
    }

    /** @return array{0: array<string, list<string>>, 1: string} */
    private static function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $pos = strpos($raw, "\n\n");
        $head = $pos === false ? $raw : substr($raw, 0, $pos);
        $body = $pos === false ? '' : substr($raw, $pos + 2);

        $headers = [];
        $current = null;
        foreach (explode("\n", $head) as $line) {
            if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t") && $current !== null) {
                $last = array_key_last($headers[$current]);
                $headers[$current][$last] .= ' '.trim($line);

                continue;
            }
            if (! str_contains($line, ':')) {
                continue;
            }
            [$name, $value] = explode(':', $line, 2);
            $current = strtolower(trim($name));
            $headers[$current][] = trim($value);
        }

        return [$headers, $body];
    }

    /** @return array{0: string, 1: array<string, string>} */
    private static function contentType(string $value): array
    {
        $pieces = explode(';', $value);
        $type = strtolower(trim(array_shift($pieces)));
        $params = [];
        foreach ($pieces as $piece) {
            if (str_contains($piece, '=')) {
                [$k, $v] = explode('=', $piece, 2);
                $params[strtolower(trim($k))] = trim(trim($v), '"');
            }
        }

        return [$type ?: 'text/plain', $params];
    }

    /** @return list<string> */
    private static function multipart(string $body, string $boundary): array
    {
        $parts = [];
        $chunks = preg_split('/^--'.preg_quote($boundary, '/').'(--)?[ \t]*$/m', $body);
        // The first chunk is the preamble; anything after the closing boundary is ignored by the split's last piece.
        array_shift($chunks);
        foreach ($chunks as $chunk) {
            $chunk = preg_replace('/^\n/', '', $chunk, 1);
            if (trim($chunk) !== '') {
                $parts[] = $chunk;
            }
            if (count($parts) >= self::MAX_PARTS) {
                break;
            }
        }

        return $parts;
    }

    private static function decodeBody(string $body, string $encoding): string
    {
        return match (strtolower(trim($encoding))) {
            'base64' => (string) base64_decode(preg_replace('/[^A-Za-z0-9+\/=]/', '', $body) ?? '', false),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
    }

    private static function toUtf8(string $text, string $charset): string
    {
        $charset = strtolower(trim($charset)) ?: 'us-ascii';
        if (! in_array($charset, ['utf-8', 'utf8', 'us-ascii', 'ascii'], true)) {
            $converted = @iconv($charset, 'UTF-8//IGNORE', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        }

        return mb_scrub($text, 'UTF-8');
    }

    public static function decodeHeader(string $value): string
    {
        if (! str_contains($value, '=?')) {
            return mb_scrub($value, 'UTF-8');
        }
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return mb_scrub($decoded === false ? mb_decode_mimeheader($value) : $decoded, 'UTF-8');
    }

    /** @return list<string> */
    private static function splitAddressList(string $value): array
    {
        $segments = [];
        $current = '';
        $quoted = false;
        $angle = false;
        $length = strlen($value);
        for ($i = 0; $i < $length; $i++) {
            $c = $value[$i];
            if ($c === '"' && ($i === 0 || $value[$i - 1] !== '\\')) {
                $quoted = ! $quoted;
            } elseif (! $quoted && $c === '<') {
                $angle = true;
            } elseif (! $quoted && $c === '>') {
                $angle = false;
            } elseif (! $quoted && ! $angle && ($c === ',' || $c === ';')) {
                $segments[] = $current;
                $current = '';

                continue;
            }
            $current .= $c;
        }
        $segments[] = $current;

        return array_values(array_filter(array_map('trim', $segments), fn ($s) => $s !== ''));
    }

    private static function htmlToText(string $html): string
    {
        $html = preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', '', $html) ?? '';
        $html = preg_replace('#<blockquote\b[^>]*>.*?</blockquote>#is', '', $html) ?? '';
        $html = preg_replace('#<br\s*/?>#i', "\n", $html) ?? '';
        $html = preg_replace('#</(p|div|li|tr|h[1-6])>#i', "\n", $html) ?? '';

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $text = preg_replace('/[^\P{C}\n\t]/u', '', $text) ?? $text;

        return trim(preg_replace("/[ \t]+\n/", "\n", $text) ?? $text);
    }
}
