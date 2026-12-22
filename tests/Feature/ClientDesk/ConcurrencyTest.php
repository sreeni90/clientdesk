<?php

namespace Tests\Feature\ClientDesk;

use App\Actions\ClientDesk\Imports;
use App\Actions\ClientDesk\QualifyContact;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Import;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsClientDesk;
use Tests\TestCase;

/**
 * A07-T03 and the import's "repeated confirmation" rule under real
 * concurrency, on MySQL or MariaDB: two processes send the same command at
 * the same moment. Exactly one deal (or one import result) comes out.
 */
class ConcurrencyTest extends TestCase
{
    use BuildsClientDesk;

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
