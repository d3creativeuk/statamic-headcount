<?php

namespace D3Creative\Headcount\Reports;

use Carbon\CarbonImmutable;
use D3Creative\Headcount\Classification\Catalogue;
use D3Creative\Headcount\Classification\Category;
use D3Creative\Headcount\Classification\Classifier;
use D3Creative\Headcount\Storage\DayStore;

/**
 * Adds up the daily totals for a period, shaped for the views.
 *
 * Shares are of page requests (not CSS, JavaScript or images), because that's
 * what "traffic" means to most people, and because bots rarely fetch assets
 * a log source can see but people always do.
 */
final class Report
{
    public const PERIODS = [7, 30, 90];

    /**
     * @return array<string, mixed>
     */
    public static function make(int $days, ?CarbonImmutable $end = null): array
    {
        $days = max(1, min(366, $days));
        $end = ($end ?? CarbonImmutable::now((string) config('app.timezone', 'UTC')))->startOfDay();
        $start = $end->subDays($days - 1);

        $categories = array_fill_keys(Category::keys(), ['r' => 0, 'p' => 0]);
        $bots = [];
        $paths = [];
        $botPaths = [];
        $visitors = ['people' => 0, 'suspect' => 0];
        $series = [];
        $hasData = false;
        $visitorCap = false;

        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $key = $date->toDateString();
            $day = is_file(DayStore::file($key)) ? DayStore::read($key) : null;
            // c and b: the day's page requests by type of traffic and by named
            // bot, so the daily chart can show any one of them.
            $point = ['date' => $key, 'people' => 0, 'suspect' => 0, 'bots' => 0, 'c' => [], 'b' => []];

            if ($day !== null) {
                $hasData = true;
                $visitorCap = $visitorCap || ! empty($day['vcap']);

                foreach ((array) ($day['c'] ?? []) as $category => $counts) {
                    $categories[$category]['r'] = ($categories[$category]['r'] ?? 0) + (int) ($counts['r'] ?? 0);
                    $categories[$category]['p'] = ($categories[$category]['p'] ?? 0) + (int) ($counts['p'] ?? 0);

                    $bucket = $category === Category::PEOPLE ? 'people' : ($category === Category::SUSPECT ? 'suspect' : 'bots');
                    $point[$bucket] += (int) ($counts['p'] ?? 0);
                    $point['c'][$category] = ($point['c'][$category] ?? 0) + (int) ($counts['p'] ?? 0);
                }

                foreach ((array) ($day['b'] ?? []) as $name => $bot) {
                    // A day counted before a bot was renamed is read under its new name.
                    $name = Classifier::RENAMED[(string) $name] ?? (string) $name;
                    $bots[$name] ??= ['name' => (string) $name, 'category' => $bot['c'] ?? Category::OTHER, 'r' => 0, 'p' => 0, 'ok' => 0, 'un' => 0];

                    foreach (['r', 'p', 'ok', 'un'] as $field) {
                        $bots[$name][$field] += (int) ($bot[$field] ?? 0);
                    }

                    if ((int) ($bot['p'] ?? 0) > 0) {
                        $point['b'][$name] = ($point['b'][$name] ?? 0) + (int) $bot['p'];
                    }
                }

                foreach ((array) ($day['pp'] ?? []) as $category => $counts) {
                    foreach ((array) $counts as $path => $count) {
                        $paths[$category][(string) $path] = ($paths[$category][(string) $path] ?? 0) + (int) $count;
                    }
                }

                foreach ((array) ($day['bp'] ?? []) as $name => $counts) {
                    $name = Classifier::RENAMED[(string) $name] ?? (string) $name;

                    foreach ((array) $counts as $path => $count) {
                        $botPaths[$name][(string) $path] = ($botPaths[$name][(string) $path] ?? 0) + (int) $count;
                    }
                }

                $visitors['people'] += (int) ($day['vis']['people'] ?? 0);
                $visitors['suspect'] += (int) ($day['vis']['suspect'] ?? 0);
            }

            $series[] = $point;
        }

        $totalPages = array_sum(array_column($categories, 'p'));
        $people = $categories[Category::PEOPLE]['p'];
        $suspect = $categories[Category::SUSPECT]['p'];
        $botPages = $totalPages - $people - $suspect;

        $rows = [];

        foreach (Category::keys() as $category) {
            $counts = $categories[$category];

            if ($counts['r'] === 0 && $counts['p'] === 0) {
                continue;
            }

            $rows[] = [
                'key' => $category,
                'label' => Category::label($category),
                'help' => Category::help($category),
                'pages' => $counts['p'],
                'requests' => $counts['r'],
                'share' => self::share($counts['p'], $totalPages),
                'top_paths' => self::top($paths[$category] ?? [], 5),
            ];
        }

        usort($bots, fn ($a, $b) => [$b['p'], $b['r']] <=> [$a['p'], $a['r']]);

        $botRows = array_map(function ($bot) use ($botPaths) {
            return $bot + [
                'label' => Category::label($bot['category']),
                'operator' => Catalogue::operator($bot['name']),
                'verification' => self::verification($bot),
                'top_paths' => self::top($botPaths[$bot['name']] ?? [], 3),
            ];
        }, array_values($bots));

        return [
            'days' => $days,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'has_data' => $hasData && ($totalPages > 0 || array_sum(array_column($categories, 'r')) > 0),
            'totals' => [
                'pages' => $totalPages,
                'requests' => array_sum(array_column($categories, 'r')),
                'people' => $people,
                'suspect' => $suspect,
                'bots' => $botPages,
                'people_share' => self::share($people, $totalPages),
                'suspect_share' => self::share($suspect, $totalPages),
                'bots_share' => self::share($botPages, $totalPages),
            ],
            'visitors' => $visitors,
            'visitor_cap' => $visitorCap,
            'categories' => $rows,
            'bots' => array_slice($botRows, 0, 30),
            // Every bot seen in the period, busiest first, for the chart's filter.
            'bot_list' => array_map(fn ($bot) => ['name' => (string) $bot['name'], 'category' => $bot['category']], $botRows),
            'ai_bots' => array_values(array_filter($botRows, fn ($bot) => $bot['category'] === Category::AI)),
            'ai_paths' => self::top($paths[Category::AI] ?? [], 15),
            'people_paths' => self::top($paths[Category::PEOPLE] ?? [], 15),
            'series' => $series,
            'series_max' => max(1, ...array_map(fn ($p) => $p['people'] + $p['suspect'] + $p['bots'], $series)),
        ];
    }

    /**
     * Percentage to one decimal place; 0 when there's nothing to divide.
     */
    public static function share(int $part, int $total): float
    {
        return $total > 0 ? round($part / $total * 100, 1) : 0.0;
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{path: string, count: int}>
     */
    private static function top(array $counts, int $limit): array
    {
        $other = $counts[DayStore::OTHER_PATHS] ?? 0;
        unset($counts[DayStore::OTHER_PATHS]);
        arsort($counts);

        $rows = [];

        foreach (array_slice($counts, 0, $limit, true) as $path => $count) {
            $rows[] = ['path' => (string) $path, 'count' => (int) $count];
        }

        if ($other > 0 && count($rows) < $limit) {
            $rows[] = ['path' => '', 'count' => $other];
        }

        return $rows;
    }

    /**
     * "verified", "unverified", "mixed" or null when the bot isn't one that
     * publishes ranges.
     *
     * @param  array<string, mixed>  $bot
     */
    private static function verification(array $bot): ?string
    {
        if ($bot['category'] === Category::IMPOSTOR) {
            return 'fake';
        }

        if ($bot['ok'] === 0 && $bot['un'] === 0) {
            return null;
        }

        $entry = null;

        foreach (Catalogue::entries() as $candidate) {
            if ($candidate['name'] === $bot['name']) {
                $entry = $candidate;
                break;
            }
        }

        if (! isset($entry['verify'])) {
            return null;
        }

        if ($bot['un'] === 0) {
            return 'verified';
        }

        return $bot['ok'] === 0 ? 'unverified' : 'mixed';
    }
}
