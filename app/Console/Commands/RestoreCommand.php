<?php

namespace App\Console\Commands;

use App\Support\Backup;
use Illuminate\Console\Command;

class RestoreCommand extends Command
{
    protected $signature = 'starter:restore {path : The backup ZIP} {--password= : Archive password} {--database= : Empty connection to restore into}';

    protected $description = 'Restore a backup into an empty database and verify record counts';

    public function handle(): int
    {
        try {
            $result = Backup::restore($this->argument('path'), $this->option('password') ?: null, $this->option('database'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Table', 'Rows'], collect($result['counts'])->map(fn ($n, $t) => [$t, $n])->values());
        $this->info("Restored backup from {$result['manifest']['created_at']} in {$result['seconds']} seconds. Record counts match.");

        return self::SUCCESS;
    }
}
