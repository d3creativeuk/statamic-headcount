<?php

namespace D3Creative\BotsVsPeople\Ingest;

use Carbon\Carbon;
use D3Creative\BotsVsPeople\Classification\Catalogue;
use D3Creative\BotsVsPeople\Storage\Aggregator;
use D3Creative\BotsVsPeople\Support\State;
use D3Creative\BotsVsPeople\Support\Storage;
use D3Creative\BotsVsPeople\Support\Visitor;
use D3Creative\BotsVsPeople\Verification\IpRanges;

/**
 * Reads access logs into the daily totals.
 *
 * Configured logs are read incrementally: the position and inode of each
 * file are kept in state.json, so every run picks up where the last one
 * stopped. When logrotate moves the file aside, the rest of the old file is
 * read from `<log>.1` (logrotate's delaycompress keeps the newest rotated
 * copy uncompressed) before starting the new one.
 *
 * Positions are saved after each batch is counted, so an interrupted run
 * never counts the same lines twice.
 */
final class LogImporter
{
    private const BATCH = 2000;

    public function __construct(private readonly Aggregator $aggregator) {}

    public static function make(): self
    {
        return new self(Aggregator::make());
    }

    /**
     * @return array<string, array{lines: int, counted: int, error: ?string}>
     */
    public function importConfigured(): array
    {
        $results = [];

        Storage::withLock('aggregate', function () use (&$results) {
            foreach ((array) config('bots-vs-people.log.paths', []) as $path) {
                if (is_string($path) && $path !== '') {
                    $results[$path] = $this->importIncremental($path);
                }
            }

            State::put('last_import', time());
        });

        return $results;
    }

    /**
     * @return array{lines: int, counted: int, error: ?string}
     */
    public function importIncremental(string $path): array
    {
        $result = ['lines' => 0, 'counted' => 0, 'error' => null];

        clearstatcache(true, $path);

        if (! is_file($path) || ! is_readable($path)) {
            $result['error'] = is_file($path)
                ? "PHP can't read {$path}. Give the PHP user read access (see the README)."
                : "{$path} doesn't exist.";
            $this->saveLogState($path, null, null, $result['error']);

            return $result;
        }

        $saved = State::all()['logs'][$path] ?? [];
        $inode = (int) @fileinode($path);
        $size = (int) @filesize($path);
        $offset = (int) ($saved['offset'] ?? 0);

        if (isset($saved['inode']) && (int) $saved['inode'] !== $inode) {
            // Rotated since the last run: finish the old file first.
            $rotated = $path . '.1';

            if (is_file($rotated) && (int) @fileinode($rotated) === (int) $saved['inode']) {
                // Commit against the old inode, so a run interrupted here
                // carries on in the rotated file next time.
                $this->readFrom($rotated, $offset, $result, fn (int $position) => $this->saveLogState($path, (int) $saved['inode'], $position, null));
            }

            $offset = 0;
        } elseif ($size < $offset) {
            // Truncated in place (copytruncate).
            $offset = 0;
        }

        $this->readFrom($path, $offset, $result, fn (int $position) => $this->saveLogState($path, $inode, $position, null));
        $this->saveLogState($path, $inode, null, null);

        return $result;
    }

    /**
     * A whole file, once, e.g. older logs from before the addon was
     * installed. .gz files are read directly. Each file is remembered by a
     * fingerprint so importing it again doesn't double the counts.
     *
     * @return array{lines: int, counted: int, error: ?string, skipped?: bool}
     */
    public function importFile(string $file, bool $force = false): array
    {
        $result = ['lines' => 0, 'counted' => 0, 'error' => null];

        if (! is_file($file) || ! is_readable($file)) {
            $result['error'] = "Can't read {$file}.";

            return $result;
        }

        $fingerprint = $this->fingerprint($file);

        if (! $force && isset(State::all()['imported'][$fingerprint])) {
            return $result + ['skipped' => true];
        }

        Storage::withLock('aggregate', function () use ($file, &$result) {
            $source = str_ends_with(strtolower($file), '.gz') ? 'compress.zlib://' . $file : $file;
            $this->readFrom($source, 0, $result, fn () => null);
        });

        State::update(function (array $state) use ($fingerprint, $file, $result) {
            $state['imported'][$fingerprint] = ['file' => basename($file), 'at' => time(), 'lines' => $result['lines']];

            return $state;
        });

        return $result;
    }

    /**
     * Count complete lines from $offset to the end of the file. A last line
     * without a newline is still being written, so it's left for next time.
     *
     * @param  array{lines: int, counted: int, error: ?string}  $result
     * @param  callable(int): mixed  $committed  called with the position after each counted batch
     */
    private function readFrom(string $file, int $offset, array &$result, callable $committed): void
    {
        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            $result['error'] = "Can't open {$file}.";

            return;
        }

        try {
            if ($offset > 0 && ! str_starts_with($file, 'compress.zlib://')) {
                fseek($handle, $offset);
            }

            $position = $offset;
            $batch = [];

            while (($line = fgets($handle)) !== false) {
                if (! str_ends_with($line, "\n")) {
                    break;
                }

                $position += strlen($line);
                $result['lines']++;

                if ($hit = $this->toHit($line)) {
                    $batch[] = $hit;
                }

                if ($result['lines'] % self::BATCH === 0) {
                    $result['counted'] += $this->flush($batch);
                    $committed($position);
                }
            }

            $result['counted'] += $this->flush($batch);
            $committed($position);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  list<Hit>  $batch
     */
    private function flush(array &$batch): int
    {
        $count = count($batch);

        if ($count > 0) {
            $this->aggregator->ingest($batch);
        }

        $batch = [];

        return $count;
    }

    public function toHit(string $line): ?Hit
    {
        $row = LogParser::parse(rtrim($line, "\r\n"));

        if ($row === null) {
            return null;
        }

        $path = Paths::normalise($row['target']);
        $userAgent = mb_substr($row['user_agent'] === '-' ? '' : $row['user_agent'], 0, 500);

        if (Exclusions::skip($path, $userAgent, $row['ip'])) {
            return null;
        }

        $date = Carbon::createFromTimestamp($row['time'], (string) config('app.timezone', 'UTC'))->toDateString();
        $entry = Catalogue::match($userAgent);

        return new Hit(
            time: $row['time'],
            method: $row['method'],
            path: $path,
            status: $row['status'],
            userAgent: $userAgent,
            visitor: Visitor::hash($row['ip'], $userAgent, $date),
            browserSignals: null,
            inRanges: isset($entry['verify']) ? IpRanges::check($row['ip'], $entry['verify']) : null,
        );
    }

    private function saveLogState(string $path, ?int $inode, ?int $offset, ?string $error): void
    {
        State::update(function (array $state) use ($path, $inode, $offset, $error) {
            $log = $state['logs'][$path] ?? [];

            if ($inode !== null) {
                $log['inode'] = $inode;
            }

            if ($offset !== null) {
                $log['offset'] = $offset;
            }

            $log['error'] = $error;
            $log['checked_at'] = time();
            $state['logs'][$path] = $log;

            return $state;
        });
    }

    private function fingerprint(string $file): string
    {
        $head = (string) @file_get_contents($file, false, null, 0, 65536);

        return sha1($head . '|' . (int) @filesize($file));
    }
}
