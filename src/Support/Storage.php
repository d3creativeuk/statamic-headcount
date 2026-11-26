<?php

namespace D3Creative\BotsVsPeople\Support;

use Illuminate\Support\Facades\Log;

/**
 * Where the addon keeps its files, and safe JSON reads and writes.
 *
 * Everything lives under storage/app/bots-vs-people:
 *   buffer.jsonl   requests recorded by the middleware, waiting to be counted
 *   days/*.json    one file of totals per day
 *   state.json     log read positions, last run times, errors to show
 *   ranges.json    the published IP ranges used to verify bots
 */
final class Storage
{
    public static function base(string $path = ''): string
    {
        $base = storage_path('app/bots-vs-people');

        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }

    public static function ensureDirectory(string $directory): void
    {
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new \RuntimeException("Could not create {$directory}");
        }
    }

    /**
     * For display: anything wrong reads as empty so the CP still renders.
     *
     * @return array<string, mixed>
     */
    public static function readJson(string $file): array
    {
        try {
            return self::decode($file) ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * For a read-modify-write. Missing reads as empty. Unreadable throws, so
     * the write aborts and the file is left alone. Present but not JSON is
     * moved aside (so its bytes can be recovered) and reads as empty, rather
     * than being silently replaced by the next write.
     *
     * @return array<string, mixed>
     */
    public static function readJsonForWrite(string $file): array
    {
        $decoded = self::decode($file, $raw);

        if ($decoded === null && is_string($raw) && trim($raw) !== '') {
            $aside = $file . '.corrupt-' . date('YmdHis');

            if (! @rename($file, $aside)) {
                throw new \RuntimeException("Could not move corrupt {$file} aside");
            }

            Log::warning("Bots vs People found {$file} unreadable as JSON and moved it to {$aside}.");
        }

        return $decoded ?? [];
    }

    /**
     * Atomic replace: write a uniquely named temp file beside the target,
     * then rename() over it, so readers never see a half-written file and a
     * failed write (full disk) leaves the old file in place.
     */
    public static function writeJson(string $file, array $data): void
    {
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);

        self::ensureDirectory(dirname($file));

        $tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';

        try {
            if (@file_put_contents($tmp, $json) !== strlen($json)) {
                throw new \RuntimeException("Could not write {$tmp}");
            }

            if (! @rename($tmp, $file)) {
                throw new \RuntimeException("Could not replace {$file}");
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /**
     * Run $callback while holding an exclusive lock, so two processes (the
     * scheduler and a CP page load, say) can't both read-modify-write the
     * same files and lose one set of counts.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withLock(string $name, callable $callback, int $timeoutSeconds = 30)
    {
        self::ensureDirectory(self::base());

        $handle = fopen(self::base(".{$name}.lock"), 'c');

        if ($handle === false) {
            throw new \RuntimeException("Could not open the {$name} lock");
        }

        try {
            $waited = 0;

            while (! flock($handle, LOCK_EX | LOCK_NB)) {
                if ($waited >= $timeoutSeconds * 10) {
                    throw new \RuntimeException("Timed out waiting for the {$name} lock");
                }

                usleep(100_000);
                $waited++;
            }

            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decode(string $file, &$raw = null): ?array
    {
        if (! is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);

        if (! is_string($raw)) {
            throw new \RuntimeException("Could not read {$file}");
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }
}
