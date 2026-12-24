<?php

namespace Tests\Unit;

use App\Support\ClientDesk\Mail\EmailMessage;
use PHPUnit\Framework\TestCase;

/** Reading real-world email shapes: encodings, multipart, replies and odd address lists. */
class EmailMessageTest extends TestCase
{
    public function test_headers_addresses_and_date(): void
    {
        $message = EmailMessage::parse(implode("\r\n", [
            'From: "Example, Avery" <Avery@Example.COM>',
            'To: Sam <sam@studio.example>, lee@elsewhere.example;',
            '  "Casey (Ops)" <casey@example.com>',
            'Cc: undisclosed-recipients:;',
            'Subject: =?ISO-8859-1?Q?R=E9sum=E9?= and',
            ' =?UTF-8?B?8J+Riw==?= wave',
            'Date: Tue, 22 Dec 2026 09:30:00 +0530 (IST)',
            'Message-ID: <ABC.123@Mail.Example.com>',
            '',
            'Hello',
        ]));

        $this->assertSame('avery@example.com', $message->from());
        $this->assertSame(['sam@studio.example', 'lee@elsewhere.example', 'casey@example.com'], $message->recipients());
        $this->assertSame('Résumé and 👋 wave', $message->subject());
        $this->assertSame('2026-12-22 04:00:00', $message->date()->format('Y-m-d H:i:s'));
        $this->assertSame('abc.123@mail.example.com', $message->messageId());
        $this->assertSame('Hello', $message->text());
    }

    public function test_multipart_prefers_plain_text_and_skips_attachments(): void
    {
        $raw = implode("\n", [
            'From: avery@example.com',
            'Content-Type: multipart/mixed; boundary="outer"',
            '',
            'preamble',
            '--outer',
            'Content-Type: multipart/alternative; boundary=inner',
            '',
            '--inner',
            'Content-Type: text/plain; charset="iso-8859-1"',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            'Caf=E9 at 3? The long line is soft-wrapped here=',
            ' and continues.',
            '--inner',
            'Content-Type: text/html; charset=utf-8',
            '',
            '<p>HTML version</p>',
            '--inner--',
            '--outer',
            'Content-Type: text/plain; name="secret.txt"',
            'Content-Disposition: attachment; filename="secret.txt"',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('attachment contents'),
            '--outer--',
            'epilogue',
        ]);

        $text = EmailMessage::parse($raw)->text();
        $this->assertSame('Café at 3? The long line is soft-wrapped here and continues.', $text);
    }

    public function test_html_only_mail_becomes_text(): void
    {
        $raw = "From: a@example.com\nContent-Type: text/html; charset=utf-8\nContent-Transfer-Encoding: base64\n\n"
            .chunk_split(base64_encode('<html><head><style>p{color:red}</style></head><body><p>Hi&nbsp;Sam,</p><p>See you <b>Friday</b>.<br>Avery</p><blockquote>old thread</blockquote><script>alert(1)</script></body></html>'));

        $text = EmailMessage::parse($raw)->text();
        $this->assertStringContainsString('Hi Sam,', $text);
        $this->assertStringContainsString("See you Friday.\nAvery", $text);
        $this->assertStringNotContainsString('old thread', $text);
        $this->assertStringNotContainsString('alert', $text);
        $this->assertStringNotContainsString('color', $text);
    }

    public function test_excerpt_drops_quoted_history_and_signature_and_is_capped(): void
    {
        $raw = "From: a@example.com\n\nSounds good.\n\nSee you then.\n\nOn Mon, 21 Dec 2026 at 10:00, Sam <sam@studio.example> wrote:\n> Shall we meet?\n> Thanks";
        $this->assertSame("Sounds good.\n\nSee you then.", EmailMessage::parse($raw)->excerpt(2000));

        $sig = "From: a@example.com\n\nThanks!\n-- \nAvery Example\nPhone 555 0100";
        $this->assertSame('Thanks!', EmailMessage::parse($sig)->excerpt(2000));

        $long = "From: a@example.com\n\n".str_repeat('word ', 1000);
        $excerpt = EmailMessage::parse($long)->excerpt(100);
        $this->assertSame(100, mb_strlen($excerpt));
        $this->assertStringEndsWith('…', $excerpt);
    }

    public function test_missing_or_broken_parts_do_not_throw(): void
    {
        $message = EmailMessage::parse('garbage without headers');
        $this->assertNull($message->from());
        $this->assertSame('(no subject)', $message->subject());
        $this->assertNull($message->date());
        $this->assertNull($message->messageId());

        $bad = EmailMessage::parse("From: a@example.com\nContent-Type: text/plain; charset=x-unknown-charset\nDate: not a date\n\n\xff\xfe broken bytes");
        $this->assertNull($bad->date());
        $this->assertTrue(mb_check_encoding($bad->text(), 'UTF-8'));

        // Deep nesting stops at a limit instead of recursing without end.
        $nested = 'From: a@example.com'."\n";
        for ($i = 0; $i < 30; $i++) {
            $nested .= "Content-Type: multipart/mixed; boundary=b$i\n\n--b$i\n";
        }
        $nested .= "Content-Type: text/plain\n\ndeep";
        $this->assertSame('', EmailMessage::parse($nested)->text());
    }
}
