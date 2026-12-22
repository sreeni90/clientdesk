<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Portable backups that need no mysqldump: each table as JSON lines plus the
 * private files, in one ZIP that can be AES-encrypted. The APP_KEY is never
 * included; keep it separately, because encrypted columns need it.
 */
class Backup
{
    public const FORMAT = 1;

    /** Framework tables with no business data. */
    public const SKIP_TABLES = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];

    public const FILE_ROOT = 'workspaces';

    public static function tables(?string $connection = null): array
    {
        $tables = DatabaseTables::of($connection);
        $tables = array_values(array_diff($tables, self::SKIP_TABLES));
        sort($tables);

        return $tables;
    }

    /** @return array{path: string, manifest: array} */
    public static function create(string $path, ?string $password = null, ?string $connection = null): array
    {
        $db = DB::connection($connection);
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot create the backup file at $path.");
        }

        $manifest = [
            'format' => self::FORMAT,
            'app' => config('app.name'),
            'starter_version' => config('starter.version'),
            'created_at' => now()->toIso8601String(),
            'driver' => $db->getDriverName(),
            'migrations' => $db->table('migrations')->orderBy('id')->pluck('migration')->all(),
            'tables' => [],
            'files' => 0,
        ];

        $temp = [];
        foreach (self::tables($connection) as $table) {
            $file = tempnam(sys_get_temp_dir(), 'bk-');
            $temp[] = $file;
            $handle = fopen($file, 'w');
            $count = 0;
            $key = Schema::connection($connection)->hasColumn($table, 'id') ? 'id' : null;
            $query = $db->table($table);
            $key ? $query->orderBy($key) : $query->orderBy(Schema::connection($connection)->getColumnListing($table)[0]);
            foreach ($query->cursor() as $row) {
                fwrite($handle, json_encode((array) $row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
                $count++;
            }
            fclose($handle);
            $zip->addFile($file, "database/$table.jsonl");
            self::encrypt($zip, "database/$table.jsonl", $password);
            $manifest['tables'][$table] = $count;
        }

        $disk = Storage::disk('local');
        foreach ($disk->allFiles(self::FILE_ROOT) as $file) {
            $zip->addFile($disk->path($file), 'files/'.$file);
            self::encrypt($zip, 'files/'.$file, $password);
            $manifest['files']++;
        }

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
        $zip->close();
        array_map('unlink', $temp);
        @chmod($path, 0600);

        return ['path' => $path, 'manifest' => $manifest];
    }

    /**
     * Restore into an empty database: run the packaged migrations, load rows
     * with foreign key checks off, copy files and compare record counts.
     *
     * @return array{manifest: array, counts: array<string, int>, seconds: float}
     */
    public static function restore(string $path, ?string $password = null, ?string $connection = null): array
    {
        $started = microtime(true);
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Cannot open the backup file.');
        }
        if ($password !== null) {
            $zip->setPassword($password);
        }

        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        if (! is_array($manifest) || ($manifest['format'] ?? null) !== self::FORMAT) {
            throw new RuntimeException('This file is not a backup in a supported format.');
        }

        $connection ??= config('database.default');
        foreach (array_diff(DatabaseTables::of($connection), self::SKIP_TABLES) as $table) {
            if (DB::connection($connection)->table($table)->exists()) {
                throw new RuntimeException("The target database is not empty (table $table has rows). Restore into an empty database.");
            }
        }

        Artisan::call('migrate', ['--database' => $connection, '--force' => true]);

        $db = DB::connection($connection);
        $known = $db->table('migrations')->pluck('migration')->all();
        $unknown = array_diff($manifest['migrations'] ?? [], $known);
        if ($unknown !== []) {
            throw new RuntimeException('The backup comes from a newer version. Install that version before restoring.');
        }

        Schema::connection($connection)->disableForeignKeyConstraints();
        try {
            foreach (array_keys($manifest['tables']) as $table) {
                $contents = $zip->getFromName("database/$table.jsonl");
                if ($contents === false) {
                    throw new RuntimeException("The backup is missing data for $table, or the password is wrong.");
                }
                $rows = [];
                foreach (preg_split('/\n/', trim($contents)) as $line) {
                    if ($line === '') {
                        continue;
                    }
                    $rows[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                    if (count($rows) === 200) {
                        $db->table($table)->insert($rows);
                        $rows = [];
                    }
                }
                if ($rows) {
                    $db->table($table)->insert($rows);
                }
            }
        } finally {
            Schema::connection($connection)->enableForeignKeyConstraints();
        }

        $disk = Storage::disk('local');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (! str_starts_with($name, 'files/'.self::FILE_ROOT.'/') || str_contains($name, '..')) {
                continue;
            }
            $data = $zip->getFromIndex($i);
            if ($data === false) {
                throw new RuntimeException('A file in the backup could not be read. Check the password.');
            }
            $disk->put(substr($name, strlen('files/')), $data);
        }
        $zip->close();

        $counts = [];
        foreach (array_keys($manifest['tables']) as $table) {
            $counts[$table] = $db->table($table)->count();
        }
        if ($counts !== $manifest['tables']) {
            throw new RuntimeException('Record counts after restore do not match the backup.');
        }

        app(Settings::class)->forget();
        Installation::forgetState();

        return ['manifest' => $manifest, 'counts' => $counts, 'seconds' => round(microtime(true) - $started, 2)];
    }

    private static function encrypt(ZipArchive $zip, string $name, ?string $password): void
    {
        if ($password !== null && $password !== '') {
            if (! $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $password)) {
                throw new RuntimeException('This PHP build cannot encrypt ZIP files. Back up without a password and encrypt the file separately.');
            }
        }
    }
}
