<?php

namespace Tests\Feature\ClientDesk;

use App\Actions\ClientDesk\Imports;
use App\Actions\ClientDesk\PortalAccounts;
use App\Actions\ClientDesk\QualifyContact;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\CrmSetting;
use App\Models\Deal;
use App\Models\Import;
use App\Models\MailAccount;
use App\Models\PortalLink;
use App\Models\SyncedEmail;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ClientDesk\MailSync;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsClientDesk;
use Tests\Concerns\FakesMailbox;
use Tests\TestCase;

/**
 * A07-T03 and the import's "repeated confirmation" rule under real
 * concurrency, on MySQL or MariaDB: two processes send the same command at
 * the same moment. Exactly one deal (or one import result) comes out. The
 * same holds for a portal sign-in link (one session) and email sync (one copy).
 */
class ConcurrencyTest extends TestCase
{
    use BuildsClientDesk;
    use FakesMailbox;

    protected function setUp(): void
    {
        parent::setUp();
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) || ! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs MySQL or MariaDB and the pcntl extension.');
        }
    }

    public function test_two_simultaneous_qualifications_create_one_deal(): void
    {
        $this->committed(function () {
            $ws = $this->crm();
            $contact = $this->contactFor($ws, $ws->owner);

            $outcomes = $this->race('contacts', $contact->id, fn () => app(QualifyContact::class)
                ->handle(User::query()->findOrFail($ws->owner_user_id), Contact::query()->findOrFail($contact->id))[1] ? 'created' : 'existing');

            $this->assertSame(['created', 'existing'], $outcomes);
            $this->assertSame(1, Deal::query()->where('contact_id', $contact->id)->count());
            $this->assertSame(1, Activity::query()->where('contact_id', $contact->id)->where('type', 'qualified')->count());
        });
    }

    public function test_two_simultaneous_import_confirmations_insert_once(): void
    {
        $this->committed(function () {
            $ws = $this->crm();
            $import = app(Imports::class)->preview($ws->owner, $ws, $this->csv("name,email\nAvery,avery@example.com\nBlake,blake@example.com\n"));
            $token = $import->previewToken();

            $outcomes = $this->race('imports', $import->id, function () use ($ws, $import, $token) {
                $result = app(Imports::class)->apply(User::query()->findOrFail($ws->owner_user_id), Workspace::query()->findOrFail($ws->id), $import->id, $token);

                return 'applied:'.$result->result_json['counts']['inserted'];
            });

            $this->assertSame(['applied:2', 'applied:2'], $outcomes, 'Both see the same, original result.');
            $this->assertSame(2, Contact::query()->where('workspace_id', $ws->id)->count());
            $this->assertSame('applied', Import::query()->findOrFail($import->id)->status);
        });
    }

    public function test_two_simultaneous_uses_of_a_portal_link_open_one_session(): void
    {
        $this->committed(function () {
            Mail::fake();
            $ws = $this->crm();
            CrmSetting::for($ws)->forceFill(['portal_enabled' => true])->save();
            $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
            app(PortalAccounts::class)->grant($ws->owner, $contact);
            $link = PortalLink::query()->sole();
            $token = $link->token_encrypted;

            $outcomes = $this->race('portal_links', $link->id, fn () => app(PortalAccounts::class)
                ->consume(Workspace::query()->findOrFail($ws->id), $token) ? 'opened' : 'refused');

            $this->assertSame(['opened', 'refused'], $outcomes);
        });
    }

    public function test_two_simultaneous_email_syncs_copy_once(): void
    {
        $this->committed(function () {
            $ws = $this->crm();
            $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
            $account = $this->mailAccount($ws);
            $this->fakeMailbox()->add($this->email('avery@example.com', 'sales@example.com', 'Hello', 'Hi'));

            $outcomes = $this->race('mail_accounts', $account->id, function () use ($account) {
                $result = app(MailSync::class)->run(MailAccount::query()->findOrFail($account->id));

                return $result === null ? 'busy' : 'copied:'.$result['copied'];
            });

            $this->assertContains($outcomes, [['busy', 'copied:1'], ['copied:0', 'copied:1']]);
            $this->assertSame(1, SyncedEmail::query()->count());
            $this->assertSame(1, Activity::query()->where('type', 'email')->count());
        });
    }

    /** Children only see committed rows, so these tests commit their fixtures and clean up after themselves. */
    private function committed(callable $test): void
    {
        Artisan::call('migrate:fresh');
        try {
            $test();
        } finally {
            Artisan::call('migrate:fresh');
        }
    }

    /** Hold the row, start two children that queue on it, release them together. @return list<string> */
    private function race(string $table, int $id, callable $work): array
    {
        $results = sys_get_temp_dir().'/clientdesk-race-'.getmypid();
        @mkdir($results);
        $holder = $this->freshConnection('race_holder');
        $holder->beginTransaction();
        $holder->select("SELECT id FROM {$table} WHERE id = ? FOR UPDATE", [$id]);

        $children = [];
        foreach ([0, 1] as $i) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                DB::setDefaultConnection($this->freshConnection('race_child_'.$i)->getName());
                try {
                    $outcome = $work();
                } catch (\Throwable $e) {
                    $outcome = 'error: '.$e->getMessage();
                }
                file_put_contents("$results/$i", $outcome);
                posix_kill(posix_getpid(), SIGKILL);
                exit(1);
            }
            $children[] = $pid;
        }

        usleep(500_000);
        $holder->commit();
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $outcomes = [];
        foreach ([0, 1] as $i) {
            $outcomes[] = trim((string) @file_get_contents("$results/$i"));
            @unlink("$results/$i");
        }
        @rmdir($results);
        sort($outcomes);

        return $outcomes;
    }

    private function freshConnection(string $name): Connection
    {
        config(["database.connections.$name" => config('database.connections.'.config('database.default'))]);

        return DB::connection($name);
    }
}
