<?php

namespace App\Console\Commands;

use App\Support\Backup;
use Illuminate\Console\Command;

class BackupCommand extends Command
{
    protected $signature = 'starter:backup {path? : Where to write the ZIP} {--password= : Encrypt the archive with AES-256} {--database= : Connection to back up}';

    protected $description = 'Back up the database and private files to a portable ZIP';

    public function handle(): int
    {
        $path = $this->argument('path') ?: storage_path('app/backups/backup-'.now()->format('Ymd-His').'.zip');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }

        $result = Backup::create($path, $this->option('password') ?: null, $this->option('database'));

        $this->table(['Table', 'Rows'], collect($result['manifest']['tables'])->map(fn ($n, $t) => [$t, $n])->values());
        $this->info("Backup written to {$result['path']} with {$result['manifest']['files']} files.");
        $this->warn('The APP_KEY is not in the backup. Store it separately; encrypted data cannot be read without it.');

        return self::SUCCESS;
    }
}
