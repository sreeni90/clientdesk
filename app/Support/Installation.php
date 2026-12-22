<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Schema;

/**
 * Installation state. The installer is closed when the installed flag exists,
 * or when a configured database already holds an installed schema, so a lost
 * flag file never reopens setup.
 */
class Installation
{
    public const INSTALLED = 'installed';

    public const NOT_INSTALLED = 'not_installed';

    public const UNKNOWN = 'unknown';

    private static ?string $memo = null;

    public static function path(string $name): string
    {
        return config('starter.paths.'.$name);
    }

    public static function flagExists(): bool
    {
        return is_file(self::path('installed_flag'));
    }

    public static function state(): string
    {
        if (self::$memo !== null) {
            return self::$memo;
        }

        if (self::flagExists()) {
            return self::$memo = self::INSTALLED;
        }

        // Without a real application key, nothing was configured yet.
        if (! self::hasRealKey()) {
            return self::$memo = self::NOT_INSTALLED;
        }

        try {
            if (Schema::hasTable('settings') && Setting::query()->whereKey('installed_at')->exists()) {
                self::writeFlag(['restored_from' => 'database']);

                return self::$memo = self::INSTALLED;
            }

            return self::$memo = self::NOT_INSTALLED;
        } catch (\Throwable) {
            // A configured but unreachable database fails closed.
            return self::$memo = self::UNKNOWN;
        }
    }

    public static function isInstalled(): bool
    {
        return self::state() === self::INSTALLED;
    }

    public static function forgetState(): void
    {
        self::$memo = null;
    }

    public static function hasRealKey(): bool
    {
        $key = (string) config('app.key');

        return $key !== '' && $key !== self::temporaryKey(create: false);
    }

    public static function writeFlag(array $data = []): void
    {
        self::ensureDirectory();
        $payload = json_encode(['installed_at' => now()->toIso8601String(), 'version' => config('starter.version')] + $data, JSON_PRETTY_PRINT);
        file_put_contents(self::path('installed_flag'), $payload, LOCK_EX);
        @chmod(self::path('installed_flag'), 0600);
        self::$memo = self::INSTALLED;
    }

    public static function secretExists(): bool
    {
        $secret = self::secret();

        return $secret !== null;
    }

    /** The setup secret, or null when missing or too short (at least 32 bytes). */
    public static function secret(): ?string
    {
        $path = self::path('setup_secret');
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $value = trim((string) file_get_contents($path));

        return strlen($value) >= 32 ? $value : null;
    }

    public static function secretMatches(string $candidate): bool
    {
        $secret = self::secret();

        return $secret !== null && hash_equals($secret, trim($candidate));
    }

    public static function secretFingerprint(): ?string
    {
        $secret = self::secret();

        return $secret ? hash('sha256', $secret) : null;
    }

    public static function removeSecret(): void
    {
        $path = self::path('setup_secret');
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * A key used only to sign the installer session before a real key exists.
     */
    public static function temporaryKey(bool $create = true): ?string
    {
        $path = self::path('temporary_key');
        if (is_file($path)) {
            return trim((string) file_get_contents($path)) ?: null;
        }
        if (! $create) {
            return null;
        }

        self::ensureDirectory();
        $key = 'base64:'.base64_encode(random_bytes(32));
        file_put_contents($path, $key, LOCK_EX);
        @chmod($path, 0600);

        return $key;
    }

    public static function journal(): array
    {
        $path = self::path('journal');

        return is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
    }

    public static function recordStep(string $step, array $data = []): void
    {
        self::ensureDirectory();
        $journal = self::journal();
        $journal['steps'][$step] = now()->toIso8601String();
        $journal = array_merge($journal, $data);
        file_put_contents(self::path('journal'), json_encode($journal, JSON_PRETTY_PRINT), LOCK_EX);
        @chmod(self::path('journal'), 0600);
    }

    public static function stepDone(string $step): bool
    {
        return isset(self::journal()['steps'][$step]);
    }

    public static function ensureDirectory(): void
    {
        $dir = dirname(self::path('installed_flag'));
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
    }
}
