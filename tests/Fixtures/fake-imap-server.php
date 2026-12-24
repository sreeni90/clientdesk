<?php

// A stand-in IMAP server for tests: just enough IMAP4rev1 for ClientDesk's
// email sync (LOGIN with quoted strings or literals, EXAMINE, UID SEARCH and
// UID FETCH of RFC822.SIZE, BODY.PEEK[] and BODY.PEEK[HEADER]).
//
// Usage: php fake-imap-server.php <mailbox.json> <port-file>
// mailbox.json: {"user": "...", "password": "...", "folder": "INBOX",
//                "uidvalidity": 7, "messages": {"<uid>": "<raw message>"}}
// The chosen port is written to <port-file>. Serves connections one after
// another until killed.

[$_, $mailboxFile, $portFile] = $argv;
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (! $server) {
    fwrite(STDERR, "listen failed: $error\n");
    exit(1);
}
file_put_contents($portFile, (string) parse_url('tcp://'.stream_socket_get_name($server, false), PHP_URL_PORT));

while ($conn = @stream_socket_accept($server, 60)) {
    $box = json_decode(file_get_contents($mailboxFile), true);
    $messages = $box['messages'];
    ksort($messages, SORT_NUMERIC);
    $authed = false;
    $selected = false;
    $send = fn (string $line) => fwrite($conn, $line."\r\n");
    $send('* OK [CAPABILITY IMAP4rev1] fake server ready');

    while (($line = fgets($conn)) !== false) {
        $line = rtrim($line, "\r\n");
        // Gather literals in the command: "... {n}" then n bytes after a continuation.
        $args = [];
        while (preg_match('/\{(\d+)\}$/', $line, $m)) {
            $send('+ go ahead');
            $literal = '';
            while (strlen($literal) < (int) $m[1]) {
                $literal .= fread($conn, (int) $m[1] - strlen($literal));
            }
            $args[] = $literal;
            $line = substr($line, 0, -strlen($m[0])).'"\x01LIT'.(count($args) - 1).'"'.rtrim((string) fgets($conn), "\r\n");
        }
        [$tag, $rest] = array_pad(explode(' ', $line, 2), 2, '');
        $parts = str_getcsv($rest, ' ', '"', '\\');
        $cmd = strtoupper($parts[0] ?? '');
        $arg = function (int $i) use ($parts, $args) {
            $v = stripcslashes($parts[$i] ?? '');

            return preg_match('/^\x01LIT(\d+)$/', $v, $m) ? $args[(int) $m[1]] : $v;
        };

        if ($cmd === 'LOGOUT') {
            $send('* BYE bye');
            $send("$tag OK LOGOUT completed");
            break;
        }
        if ($cmd === 'CAPABILITY') {
            $send('* CAPABILITY IMAP4rev1');
            $send("$tag OK done");
        } elseif ($cmd === 'LOGIN') {
            if ($arg(1) === $box['user'] && $arg(2) === $box['password']) {
                $authed = true;
                $send("$tag OK LOGIN completed");
            } else {
                $send("$tag NO [AUTHENTICATIONFAILED] Invalid credentials");
            }
        } elseif (! $authed) {
            $send("$tag BAD not authenticated");
        } elseif ($cmd === 'EXAMINE' || $cmd === 'SELECT') {
            if (strcasecmp($arg(1), $box['folder']) !== 0) {
                $send("$tag NO no such folder");

                continue;
            }
            $selected = true;
            $uids = array_map('intval', array_keys($messages));
            $send('* '.count($messages).' EXISTS');
            $send('* OK [UIDVALIDITY '.$box['uidvalidity'].'] UIDs valid');
            $send('* OK [UIDNEXT '.(($uids ? max($uids) : 0) + 1).'] next');
            $send("$tag OK [READ-ONLY] EXAMINE completed");
        } elseif (! $selected) {
            $send("$tag BAD no folder selected");
        } elseif ($cmd === 'UID' && strtoupper($parts[1] ?? '') === 'SEARCH') {
            // Only "UID SEARCH UID n:*" is used.
            preg_match('/(\d+):\*/', $rest, $m);
            $from = (int) ($m[1] ?? 1);
            $uids = array_map('intval', array_keys($messages));
            $found = array_filter($uids, fn ($u) => $u >= $from);
            if (! $found && $uids) {
                $found = [max($uids)]; // as real servers do for n:*
            }
            $send('* SEARCH'.($found ? ' '.implode(' ', $found) : ''));
            $send("$tag OK SEARCH completed");
        } elseif ($cmd === 'UID' && strtoupper($parts[1] ?? '') === 'FETCH') {
            $uid = (int) ($parts[2] ?? 0);
            $raw = $messages[(string) $uid] ?? null;
            if ($raw !== null) {
                $seq = array_search((string) $uid, array_map('strval', array_keys($messages)), true) + 1;
                $raw = str_replace(["\r\n", "\n"], ["\n", "\r\n"], $raw);
                if (stripos($rest, 'RFC822.SIZE') !== false) {
                    $send("* $seq FETCH (UID $uid RFC822.SIZE ".strlen($raw).')');
                } elseif (stripos($rest, 'BODY.PEEK[HEADER]') !== false) {
                    $header = substr($raw, 0, (strpos($raw, "\r\n\r\n") ?: strlen($raw) - 4) + 4);
                    fwrite($conn, "* $seq FETCH (UID $uid BODY[HEADER] {".strlen($header)."}\r\n".$header.")\r\n");
                } else {
                    fwrite($conn, "* $seq FETCH (BODY[] {".strlen($raw)."}\r\n".$raw." UID $uid)\r\n");
                }
            }
            $send("$tag OK FETCH completed");
        } else {
            $send("$tag BAD unknown command");
        }
    }
    fclose($conn);
}
