<?php

namespace App\Support;

use RuntimeException;

/**
 * Writes a private .env file atomically: temporary file, fsync, rename.
 */
class EnvWriter
{
    public static function format(array $values): string
    {
        $lines = [];
        foreach ($values as $key => $value) {
            if (! preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
                throw new RuntimeException("Invalid environment key [$key].");
            }
            $lines[] = $key.'='.self::quote($value);
        }

        return implode("\n", $lines)."\n";
    }

    public static function quote(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $value = (string) $value;
        if (preg_match('/[\r\n\0]/', $value)) {
            throw new RuntimeException('Environment values cannot contain line breaks.');
        }
        if ($value !== '' && preg_match('/^[A-Za-z0-9_.:\/@+-]+$/', $value)) {
            return $value;
        }

        // Double quotes, escaping backslashes, quotes and variable interpolation.
        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }

    public static function write(string $path, array $values): void
    {
        $directory = dirname($path);
        $temp = tempnam($directory, '.env-tmp-');
        if ($temp === false) {
            throw new RuntimeException('Cannot create a temporary file next to the environment file.');
        }

        try {
            $handle = fopen($temp, 'w');
            fwrite($handle, self::format($values));
            fflush($handle);
            if (function_exists('fsync')) {
                fsync($handle);
            }
            fclose($handle);
            @chmod($temp, 0600);

            if (! rename($temp, $path)) {
                throw new RuntimeException('Cannot move the environment file into place.');
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }
}
