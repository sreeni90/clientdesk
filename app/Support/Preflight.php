<?php

namespace App\Support;

/**
 * Read-only checks the installer runs before it writes anything.
 */
class Preflight
{
    public const EXTENSIONS = ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'mbstring', 'openssl', 'pcre', 'pdo', 'pdo_mysql', 'session', 'tokenizer', 'xml'];

    /** @return list<array{label: string, ok: bool, detail: string, required: bool}> */
    public static function run(): array
    {
        $checks = [];

        $checks[] = self::check('PHP 8.3 or newer', version_compare(PHP_VERSION, '8.3.0', '>='), 'Running '.PHP_VERSION);

        foreach (self::EXTENSIONS as $extension) {
            $checks[] = self::check("PHP extension: $extension", extension_loaded($extension), extension_loaded($extension) ? 'Loaded' : 'Missing');
        }
        $checks[] = self::check('PHP extension: gd (image processing)', extension_loaded('gd'), extension_loaded('gd') ? 'Loaded' : 'Missing, image features stay disabled', required: false);

        foreach (['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache'), 'private configuration directory' => dirname(Installation::path('env'))] as $label => $path) {
            $checks[] = self::check("Writable: $label", is_dir($path) && is_writable($path), is_writable($path) ? 'Writable' : 'Not writable by the web server');
        }

        $checks[] = self::check('Compiled assets present', is_file(public_path('build/manifest.json')), is_file(public_path('build/manifest.json')) ? 'Found' : 'public/build/manifest.json is missing; upload the release ZIP contents again');
        $checks[] = self::check('No cached configuration', ! app()->configurationIsCached(), app()->configurationIsCached() ? 'Delete bootstrap/cache/config.php before setup' : 'OK');
        $checks[] = self::check('Debug mode off', ! config('app.debug') || app()->environment('local', 'testing'), config('app.debug') ? 'APP_DEBUG is on' : 'Off', required: false);

        return $checks;
    }

    public static function passes(array $checks): bool
    {
        foreach ($checks as $check) {
            if ($check['required'] && ! $check['ok']) {
                return false;
            }
        }

        return true;
    }

    private static function check(string $label, bool $ok, string $detail, bool $required = true): array
    {
        return compact('label', 'ok', 'detail', 'required');
    }
}
