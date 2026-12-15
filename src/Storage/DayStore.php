<?php

namespace D3Creative\Headcount\Storage;

use D3Creative\Headcount\Support\Storage;

/**
 * One JSON file of totals per day (storage/app/headcount/days).
 *
 *   c     per category: r = all requests, p = page requests (not assets)
 *   b     per bot name: c = category, r, p, ok = verified, un = not verifiable
 *   pp    per category: page requests by path (top N, the rest in OTHER_PATHS)
 *   bp    per bot name: page requests by path (top N)
 *   nf    paths that returned 404 or 410 to anything but a person (top N)
 *   vis   daily unique visitors: people, suspect
 *   vmap  today's and yesterday's browser visitors (hash => 1 real, 0 not yet,
 *         2 crawler), dropped by the nightly prune once the day can't change
 */
final class DayStore
{
    public const OTHER_PATHS = '__other__';

    public static function directory(): string
    {
        return Storage::base('days');
    }

    public static function file(string $date): string
    {
        return self::directory() . '/' . $date . '.json';
    }

    /**
     * @return array<string, mixed>
     */
    public static function read(string $date): array
    {
        return Storage::readJson(self::file($date)) ?: self::blank($date);
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     */
    public static function update(string $date, callable $change): void
    {
        Storage::withLock('days', function () use ($date, $change) {
            $day = Storage::readJsonForWrite(self::file($date)) ?: self::blank($date);
            $day = $change($day);
            $day['updated_at'] = time();

            Storage::writeJson(self::file($date), $day);
        });
    }

    /**
     * Dates with a file, oldest first.
     *
     * @return list<string>
     */
    public static function dates(): array
    {
        $files = glob(self::directory() . '/*.json') ?: [];
        $dates = [];

        foreach ($files as $file) {
            $name = basename($file, '.json');

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $name)) {
                $dates[] = $name;
            }
        }

        sort($dates);

        return $dates;
    }

    public static function delete(string $date): void
    {
        @unlink(self::file($date));
    }

    /**
     * @return array<string, mixed>
     */
    public static function blank(string $date): array
    {
        return [
            'v' => 1,
            'date' => $date,
            'c' => [],
            'b' => [],
            'pp' => [],
            'bp' => [],
            'vis' => ['people' => 0, 'suspect' => 0],
            'vmap' => [],
        ];
    }
}
