<?php

namespace App\Support;

use App\Actions\Workspaces\CreateWorkspace;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Runs setup in recorded steps so an interrupted install can resume, and
 * touches nothing until the database has been reached and found empty.
 */
class Installer
{
    public const CONNECTION = 'install';

    /** Browser setup: write the private configuration, then migrate and create the owner. */
    public function run(array $data): void
    {
        $this->configureConnection($data);
        $this->assertConnects();
        $fingerprint = $this->fingerprint($data);
        $this->assertEmptyOrResumable($fingerprint);

        $this->withLock(function () use ($data, $fingerprint) {
            $key = Installation::hasRealKey() ? (string) config('app.key') : 'base64:'.base64_encode(random_bytes(32));

            if (! Installation::stepDone('config_written')) {
                EnvWriter::write(Installation::path('env'), $this->environment($data, $key));
                Installation::recordStep('config_written', ['database_fingerprint' => $fingerprint]);
            }

            config(['app.key' => $key, 'database.default' => self::CONNECTION]);
            app()->forgetInstance('encrypter');
            Crypt::clearResolvedInstance('encrypter');

            $this->finish(self::CONNECTION, $data);
        });
    }

    /** CLI setup against the connection already configured in .env. */
    public function runFromCli(array $data): void
    {
        $this->withLock(fn () => $this->finish(config('database.default'), $data));
    }

    private function finish(string $connection, array $data): void
    {
        if (! Installation::stepDone('migrated')) {
            $exit = Artisan::call('migrate', ['--database' => $connection, '--force' => true]);
            if ($exit !== 0) {
                throw new \RuntimeException('Migrations failed. Setup can be resumed after the cause is fixed.');
            }
            Installation::recordStep('migrated');
        }

        if (! Installation::stepDone('owner_created')) {
            $this->createOwner($data);
            Installation::recordStep('owner_created');
        }

        $this->close();
    }

    private function createOwner(array $data): void
    {
        DB::transaction(function () use ($data) {
            $owner = User::query()->where('email', User::normalizeEmail($data['owner_email']))->first()
                ?? new User;

            $owner->fill([
                'name' => $data['owner_name'],
                'email' => $data['owner_email'],
                'password' => $data['owner_password'],
                'timezone' => $data['timezone'],
            ]);
            // Possession of the setup secret proves control of the installation.
            $owner->forceFill(['is_operator' => true, 'email_verified_at' => now()])->save();

            if (! $owner->workspaces()->exists()) {
                app(CreateWorkspace::class)->handle($owner, ['name' => $data['workspace_name'], 'timezone' => $data['timezone']]);
            }

            $settings = app(Settings::class);
            $settings->set('registration_mode', 'invite');
            $settings->set('workspace_creation', 'operators');
            $settings->set('installed_at', now()->toIso8601String());
            $settings->set('installed_version', config('starter.version'));
        });
    }

    private function close(): void
    {
        Installation::writeFlag();
        Installation::recordStep('closed');
        Installation::removeSecret();
        $temporary = Installation::path('temporary_key');
        if (is_file($temporary)) {
            @unlink($temporary);
        }
    }

    private function configureConnection(array $data): void
    {
        $base = config('database.connections.'.$data['db_driver']);
        config(['database.connections.'.self::CONNECTION => array_merge($base, [
            'driver' => $data['db_driver'],
            'host' => $data['db_host'],
            'port' => (int) $data['db_port'],
            'database' => $data['db_database'],
            'username' => $data['db_username'],
            'password' => (string) ($data['db_password'] ?? ''),
            'url' => null,
            'options' => [\PDO::ATTR_TIMEOUT => 5] + ($base['options'] ?? []),
        ])]);
        DB::purge(self::CONNECTION);
    }

    private function assertConnects(): void
    {
        try {
            DB::connection(self::CONNECTION)->getPdo();
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['db_host' => 'Could not connect to the database with these details. Nothing was changed.']);
        }
    }

    private function assertEmptyOrResumable(string $fingerprint): void
    {
        $tables = DatabaseTables::of(self::CONNECTION);

        if ($tables === []) {
            return;
        }

        $journal = Installation::journal();
        $resumable = isset($journal['steps']['config_written'])
            && ($journal['database_fingerprint'] ?? null) === $fingerprint
            && in_array('migrations', $tables, true);

        if (! $resumable) {
            throw ValidationException::withMessages(['db_database' => 'This database already contains tables. Use an empty database for a new installation. Nothing was changed.']);
        }
    }

    private function withLock(callable $callback): void
    {
        Installation::ensureDirectory();
        $handle = fopen(Installation::path('lock'), 'c');
        if (! $handle || ! flock($handle, LOCK_EX | LOCK_NB)) {
            throw ValidationException::withMessages(['preflight' => 'Another setup attempt is running. Wait a minute and reload this page.']);
        }

        try {
            $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function fingerprint(array $data): string
    {
        return hash('sha256', implode('|', [$data['db_driver'], $data['db_host'], $data['db_port'], $data['db_database']]));
    }

    private function environment(array $data, string $key): array
    {
        $https = str_starts_with($data['app_url'], 'https://');
        $mail = ! empty($data['mail_host']);

        return [
            'APP_NAME' => $data['app_name'],
            'APP_ENV' => 'production',
            'APP_KEY' => $key,
            'APP_DEBUG' => false,
            'APP_URL' => $data['app_url'],
            'APP_LOCALE' => 'en',
            'LOG_CHANNEL' => 'daily',
            'LOG_LEVEL' => 'warning',
            'DB_CONNECTION' => $data['db_driver'],
            'DB_HOST' => $data['db_host'],
            'DB_PORT' => (string) $data['db_port'],
            'DB_DATABASE' => $data['db_database'],
            'DB_USERNAME' => $data['db_username'],
            'DB_PASSWORD' => (string) ($data['db_password'] ?? ''),
            'SESSION_DRIVER' => 'file',
            'SESSION_SECURE_COOKIE' => $https,
            'CACHE_STORE' => 'file',
            'QUEUE_CONNECTION' => 'sync',
            'FILESYSTEM_DISK' => 'local',
            'MAIL_MAILER' => $mail ? 'smtp' : 'log',
            'MAIL_SCHEME' => $data['mail_scheme'] ?? null,
            'MAIL_HOST' => $data['mail_host'] ?? null,
            'MAIL_PORT' => isset($data['mail_port']) ? (string) $data['mail_port'] : null,
            'MAIL_USERNAME' => $data['mail_username'] ?? null,
            'MAIL_PASSWORD' => $data['mail_password'] ?? null,
            'MAIL_TIMEOUT' => '10',
            'MAIL_FROM_ADDRESS' => $data['mail_from_address'] ?? 'no-reply@'.(parse_url($data['app_url'], PHP_URL_HOST) ?: 'localhost'),
            'MAIL_FROM_NAME' => $data['app_name'],
        ];
    }
}
