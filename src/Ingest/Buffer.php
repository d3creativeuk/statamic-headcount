<?php

namespace D3Creative\BotsVsPeople\Ingest;

use D3Creative\BotsVsPeople\Support\Storage;

/**
 * Requests recorded by the middleware, one JSON line each, waiting for the
 * scheduler to count them. Appending a line is all a web request does, so
 * recording costs a page next to nothing.
 *
 * Capped at bots-vs-people.limits.buffer_megabytes: if the scheduler isn't
 * running, recording stops at the cap rather than filling the disk, and the
 * Control Panel says so.
 */
final class Buffer
{
    public static function file(): string
    {
        return Storage::base('buffer.jsonl');
    }

    public static function fullMarker(): string
    {
        return Storage::base('buffer.full');
    }

    public static function append(Hit $hit): bool
    {
        $file = self::file();
        $limit = max(1, (int) config('bots-vs-people.limits.buffer_megabytes', 20)) * 1024 * 1024;

        clearstatcache(true, $file);

        if (is_file($file) && filesize($file) >= $limit) {
            @touch(self::fullMarker());

            return false;
        }

        Storage::ensureDirectory(dirname($file));

        $line = json_encode($hit->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
        $handle = @fopen($file, 'a');

        if ($handle === false) {
            return false;
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                return false;
            }

            $written = fwrite($handle, $line);
            fflush($handle);
            flock($handle, LOCK_UN);

            return $written === strlen($line);
        } finally {
            fclose($handle);
        }
    }

    public static function size(): int
    {
        clearstatcache(true, self::file());

        return is_file(self::file()) ? (int) filesize(self::file()) : 0;
    }

    /**
     * Take everything buffered so far and empty the buffer, under the same
     * lock writers use, so no line is read twice or half-read. Lines that
     * don't decode are dropped.
     *
     * @return list<string> raw lines, so a failed count can put them back
     */
    public static function take(): array
    {
        $file = self::file();

        if (! is_file($file)) {
            return [];
        }

        $handle = @fopen($file, 'c+');

        if ($handle === false) {
            throw new \RuntimeException("Could not open {$file}");
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                throw new \RuntimeException("Could not lock {$file}");
            }

            $contents = stream_get_contents($handle);
            ftruncate($handle, 0);
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }

        @unlink(self::fullMarker());

        return array_values(array_filter(explode("\n", (string) $contents), fn ($line) => trim($line) !== ''));
    }

    /**
     * Put lines back after a failed count.
     *
     * @param  list<string>  $lines
     */
    public static function restore(array $lines): void
    {
        if ($lines === []) {
            return;
        }

        Storage::ensureDirectory(dirname(self::file()));
        file_put_contents(self::file(), implode("\n", $lines) . "\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * @param  list<string>  $lines
     * @return list<Hit>
     */
    public static function decode(array $lines): array
    {
        $hits = [];

        foreach ($lines as $line) {
            $row = json_decode($line, true);

            if (is_array($row) && ($hit = Hit::fromArray($row))) {
                $hits[] = $hit;
            }
        }

        return $hits;
    }
}
