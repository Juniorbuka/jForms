<?php

namespace Jevo\JForms;

use RuntimeException;

final class TokenSecret
{
    public static function configuredKey(): string
    {
        $key = (string) config('app.key', '');
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            $key = $decoded === false ? '' : $decoded;
        }

        if ($key === '') {
            $key = (string) config('jevo.jforms.token_secret', config('jforms.token_secret', ''));
        }

        return $key;
    }

    public static function generatedKey(): string
    {
        $path = self::path();
        if (!file_exists($path)) {
            return '';
        }
        if (is_link($path) || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('The generated jForms token secret is not a readable regular file.');
        }

        $encoded = file_get_contents($path);
        $key = $encoded === false ? false : base64_decode(trim($encoded), true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('The generated jForms token secret is invalid; configure token_secret or restore the secret file.');
        }

        return $key;
    }

    public static function ensureGenerated(): void
    {
        if (self::configuredKey() !== '') {
            return;
        }

        $path = self::path();
        if (file_exists($path)) {
            self::generatedKey();
            if (!chmod($path, 0600)) {
                throw new RuntimeException('Unable to secure the generated jForms token secret file.');
            }
            return;
        }

        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create the jForms secret directory.');
        }

        $encoded = base64_encode(random_bytes(32)) . PHP_EOL;
        $previousUmask = umask(0077);
        try {
            $file = fopen($path, 'x');
        } finally {
            umask($previousUmask);
        }

        if ($file === false) {
            if (file_exists($path)) {
                self::generatedKey();
                return;
            }
            throw new RuntimeException('Unable to create the jForms token secret file.');
        }

        $writeComplete = false;
        try {
            $offset = 0;
            while ($offset < strlen($encoded)) {
                $written = fwrite($file, substr($encoded, $offset));
                if ($written === false || $written === 0) {
                    throw new RuntimeException('Unable to write the jForms token secret file.');
                }
                $offset += $written;
            }
            if (!fflush($file)) {
                throw new RuntimeException('Unable to write the jForms token secret file.');
            }
            $writeComplete = true;
        } finally {
            $closed = fclose($file);
            if (!$writeComplete || !$closed) {
                if (is_file($path) && !unlink($path)) {
                    throw new RuntimeException('Unable to remove the incomplete jForms token secret file.');
                }
            }
            if (!$closed) {
                throw new RuntimeException('Unable to close the jForms token secret file.');
            }
        }

        if (!chmod($path, 0600)) {
            throw new RuntimeException('Unable to secure the generated jForms token secret file.');
        }
        self::generatedKey();
    }

    private static function path(): string
    {
        return storage_path('app/jforms-token-secret');
    }
}
