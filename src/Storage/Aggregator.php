<?php

namespace D3Creative\Headcount\Storage;

use Carbon\Carbon;
use D3Creative\Headcount\Classification\Category;
use D3Creative\Headcount\Classification\Classifier;
use D3Creative\Headcount\Ingest\Buffer;
use D3Creative\Headcount\Ingest\Hit;
use D3Creative\Headcount\Support\Storage;
use D3Creative\Headcount\Support\State;

/**
 * Turns requests into daily totals.
 *
 * Browser-looking visitors are judged per batch in two passes: first find
 * every visitor in the batch that showed signs of a real browser (the right
 * headers, or fetching the page's CSS, JavaScript and images), then count
 * each request. A page and the assets it loads arrive within a second or
 * two, so they land in the same batch. A visitor stays "real" for the rest
 * of the day once it has shown those signs.
 *
 * A visitor that asks for a file only crawlers read (a sitemap, robots.txt)
 * is a crawler for the rest of the day, whatever signs it shows: crawlers
 * built on a real browser send the same headers and fetch the same assets.
 */
final class Aggregator
{
    /** Values in a day's vmap. */
    private const NOT_YET = 0;

    private const REAL = 1;

    private const CRAWLER = 2;

    public function __construct(private readonly Classifier $classifier) {}

    public static function make(): self
    {
        return new self(Classifier::fromConfig());
    }

    /**
     * Count everything the middleware has buffered.
     *
     * @return int requests counted
     */
    public function flushBuffer(): int
    {
        return Storage::withLock('aggregate', function () {
            $lines = Buffer::take();

            if ($lines === []) {
                State::put('last_aggregate', time());

                return 0;
            }

            try {
                $hits = Buffer::decode($lines);
                $this->ingest($hits);
            } catch (\Throwable $e) {
                Buffer::restore($lines);

                throw $e;
            }

            State::put('last_aggregate', time());

            return count($hits);
        });
    }

    /**
     * @param  iterable<Hit>  $hits
     */
    public function ingest(iterable $hits): void
    {
        $timezone = (string) config('app.timezone', 'UTC');
        $byDate = [];

        foreach ($hits as $hit) {
            $date = Carbon::createFromTimestamp($hit->time, $timezone)->toDateString();
            $byDate[$date][] = $hit;
        }

        foreach ($byDate as $date => $dayHits) {
            DayStore::update($date, fn (array $day) => $this->apply($day, $dayHits));
        }
    }

    /**
     * @param  array<string, mixed>  $day
     * @param  list<Hit>  $hits
     * @return array<string, mixed>
     */
    public function apply(array $day, array $hits): array
    {
        $pathLimit = max(10, (int) config('headcount.limits.paths_per_category', 300));
        $botPathLimit = max(5, (int) config('headcount.limits.paths_per_bot', 50));
        $visitorLimit = max(100, (int) config('headcount.limits.visitors_per_day', 50000));

        $vmap = $day['vmap'] ?? [];
        $day['vis'] = ($day['vis'] ?? []) + ['people' => 0, 'suspect' => 0];

        // Pass 1: which browser-looking visitors in this batch behaved like a
        // real browser, and which asked for a file only crawlers read.
        $real = [];
        $crawlers = [];

        foreach ($hits as $hit) {
            if (! Classifier::looksLikeBrowser($hit->userAgent)) {
                continue;
            }

            if ($this->classifier->isCrawlerFile($hit->path)) {
                $crawlers[$hit->visitor] = true;
            }

            if ($hit->browserSignals === true || ($hit->browserSignals === null && $hit->isBrowserEvidence())) {
                $real[$hit->visitor] = true;
            }
        }

        // Pass 2: count.
        foreach ($hits as $hit) {
            $known = $vmap[$hit->visitor] ?? null;
            $isCrawler = $known === self::CRAWLER || isset($crawlers[$hit->visitor]);
            $isReal = ! $isCrawler && ($known === self::REAL || isset($real[$hit->visitor]));
            $result = $this->classifier->classify($hit, $isReal);
            $category = $result['category'];
            $isPage = ! $hit->isAsset();

            $day['c'][$category]['r'] = ($day['c'][$category]['r'] ?? 0) + 1;
            $day['c'][$category]['p'] = ($day['c'][$category]['p'] ?? 0) + ($isPage ? 1 : 0);

            if ($isPage) {
                self::addCapped($day['pp'][$category], $hit->path, $pathLimit);
            }

            // Paths that don't exist, asked for by anything but a person:
            // what's still getting past the web server's own blocks.
            if (in_array($hit->status, [404, 410], true) && $category !== Category::PEOPLE) {
                self::addCapped($day['nf'], $hit->path, $pathLimit);
            }

            if ($bot = $result['bot']) {
                $entry = $day['b'][$bot] ?? ['c' => $category, 'r' => 0, 'p' => 0, 'ok' => 0, 'un' => 0];
                $entry['r']++;
                $entry['p'] += $isPage ? 1 : 0;

                if ($result['verified'] === true) {
                    $entry['ok']++;
                } elseif ($result['verified'] === null && $category !== Category::IMPOSTOR) {
                    $entry['un']++;
                }

                $day['b'][$bot] = $entry;

                if ($isPage) {
                    self::addCapped($day['bp'][$bot], $hit->path, $botPathLimit);
                }
            }

            if ($category === Category::PEOPLE || $category === Category::SUSPECT) {
                $state = $isCrawler ? self::CRAWLER : ($isReal ? self::REAL : self::NOT_YET);

                if ($known === null) {
                    if (count($vmap) < $visitorLimit) {
                        $vmap[$hit->visitor] = $state;
                        $day['vis'][$state === self::REAL ? 'people' : 'suspect']++;
                    } else {
                        $day['vcap'] = true;
                    }
                } elseif ($known !== $state && $known !== self::CRAWLER) {
                    if ($known === self::REAL) {
                        // Counted as a person, then asked for a crawler file.
                        self::moveVisitor($day, 'people', 'suspect');
                    } elseif ($state === self::REAL) {
                        // Showed it's a real browser later in the day.
                        self::moveVisitor($day, 'suspect', 'people');
                    }

                    $vmap[$hit->visitor] = $state;
                }
            }
        }

        $day['vmap'] = $vmap;

        return $day;
    }

    /**
     * @param  array<string, mixed>  $day
     */
    private static function moveVisitor(array &$day, string $from, string $to): void
    {
        $day['vis'][$from] = max(0, $day['vis'][$from] - 1);
        $day['vis'][$to]++;
    }

    /**
     * Increment $map[$key], keeping at most $limit keys. Once full, new keys
     * are added up under OTHER_PATHS so a scanner can't grow the file forever.
     *
     * @param  array<string, int>|null  $map
     */
    private static function addCapped(?array &$map, string $key, int $limit): void
    {
        $map ??= [];

        if (isset($map[$key])) {
            $map[$key]++;
        } elseif (count($map) < $limit) {
            $map[$key] = 1;
        } else {
            $map[DayStore::OTHER_PATHS] = ($map[DayStore::OTHER_PATHS] ?? 0) + 1;
        }
    }
}
