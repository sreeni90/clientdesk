<?php

namespace Tests\Feature\ClientDesk;

use App\Models\Activity;
use App\Support\ClientDesk\Mail\ImapClient;
use App\Support\ClientDesk\Mail\MailSyncException;
use App\Support\ClientDesk\MailSync;
use Symfony\Component\Process\Process;
use Tests\Concerns\BuildsClientDesk;
use Tests\Concerns\FakesMailbox;
use Tests\TestCase;

/**
 * The real IMAP client against a stand-in IMAP server on 127.0.0.1
 * (tests/Fixtures/fake-imap-server.php). No real mail provider is involved.
 */
class ImapClientTest extends TestCase
{
    use BuildsClientDesk;
    use FakesMailbox;

    private Process $server;

    private int $port;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/fake-imap-'.uniqid();
        mkdir($this->dir);
        file_put_contents($this->dir.'/box.json', json_encode([
            'user' => 'sales@example.com',
            'password' => 'pässwörd "quoted" \\ slash',
            'folder' => 'INBOX',
            'uidvalidity' => 7,
            'messages' => [
                '3' => $this->email('Avery <avery@example.com>', 'sales@example.com', 'Hello from Avery', "Hi team,\nCan we talk on Friday?"),
                '8' => $this->email('newsletter@shop.example', 'sales@example.com', 'Sale', 'Buy'),
            ],
        ]));
        $this->server = new Process([PHP_BINARY, base_path('tests/Fixtures/fake-imap-server.php'), $this->dir.'/box.json', $this->dir.'/port']);
        $this->server->start();
        $deadline = microtime(true) + 5;
        while (! is_file($this->dir.'/port') || trim((string) file_get_contents($this->dir.'/port')) === '') {
            if (microtime(true) > $deadline || ! $this->server->isRunning()) {
                $this->fail('The stand-in IMAP server did not start: '.$this->server->getErrorOutput());
            }
            usleep(20000);
        }
        $this->port = (int) file_get_contents($this->dir.'/port');
    }

    protected function tearDown(): void
    {
        $this->server->stop(0);
        @unlink($this->dir.'/box.json');
        @unlink($this->dir.'/port');
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function client(): ImapClient
    {
        return new ImapClient('127.0.0.1', $this->port, 'none', 5);
    }

    public function test_it_signs_in_with_a_literal_password_and_reads_without_changing_anything(): void
    {
        $client = $this->client();
        $client->login('sales@example.com', 'pässwörd "quoted" \\ slash');

        $this->assertSame(['uidvalidity' => 7, 'uidnext' => 9, 'exists' => 2], $client->open('INBOX'));
        $this->assertSame([3, 8], $client->uidsAfter(0));
        $this->assertSame([8], $client->uidsAfter(3));
        $this->assertSame([], $client->uidsAfter(8), 'n:* returns the last message, which is not new.');

        $raw = $client->fetch(3);
        $this->assertSame($client->size(3), strlen($raw));
        $this->assertStringContainsString('Can we talk on Friday?', $raw);
        $header = $client->fetchHeader(3);
        $this->assertStringContainsString('Subject: Hello from Avery', $header);
        $this->assertStringNotContainsString('Friday', $header);
        $client->close();
    }

    public function test_wrong_credentials_and_folders_give_clear_reasons(): void
    {
        $client = $this->client();
        try {
            $client->login('sales@example.com', 'wrong');
            $this->fail('Login should fail');
        } catch (MailSyncException $e) {
            $this->assertSame('login_failed', $e->reason);
        }
        $client->close(); // the stand-in serves one connection at a time

        $client = $this->client();
        $client->login('sales@example.com', 'pässwörd "quoted" \\ slash');
        try {
            $client->open('Archive');
            $this->fail('Open should fail');
        } catch (MailSyncException $e) {
            $this->assertSame('folder_missing', $e->reason);
        }
    }

    public function test_a_closed_port_is_a_connection_failure(): void
    {
        $this->server->stop(0);
        $this->expectException(MailSyncException::class);
        $this->client();
    }

    public function test_a_full_sync_through_the_real_client(): void
    {
        $ws = $this->crm();
        $avery = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $account = $this->mailAccount($ws, ['host' => '127.0.0.1', 'port' => $this->port, 'security' => 'none', 'password_encrypted' => 'pässwörd "quoted" \\ slash']);

        // Local addresses are refused by default.
        try {
            app(MailSync::class)->run($account);
            $this->fail('A private host should be refused');
        } catch (MailSyncException $e) {
            $this->assertSame('private_host', $e->reason);
        }

        config(['clientdesk.mail_sync.allow_private_hosts' => true]);
        $this->assertSame(['copied' => 1, 'skipped' => 1, 'more' => false], app(MailSync::class)->run($account->fresh()));
        $activity = Activity::query()->where('type', 'email')->sole();
        $this->assertSame($avery->id, $activity->contact_id);
        $this->assertStringContainsString('Can we talk on Friday?', $activity->note);
        $this->assertSame(8, $account->fresh()->last_uid);
        $this->assertSame(7, $account->fresh()->uidvalidity);

        // Run again: nothing new, nothing copied twice.
        $this->assertSame(['copied' => 0, 'skipped' => 0, 'more' => false], app(MailSync::class)->run($account->fresh()));
    }
}
