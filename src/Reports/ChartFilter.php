<?php

namespace D3Creative\Headcount\Reports;

use D3Creative\Headcount\Classification\Catalogue;
use D3Creative\Headcount\Classification\Category;

/**
 * What the daily chart shows: all traffic stacked, one of humans, suspected
 * bots or bots, one type of bot (AI crawlers, SEO tools), or one bot by name.
 *
 * In the URL it's ?show=all|people|suspect|bots, a category key such as
 * ?show=ai, or ?show=bot:GPTBot, which is also each combobox option's value.
 * ?type= takes a typed label or bot name instead, for links written by hand.
 */
final class ChartFilter
{
    private const BUCKETS = ['people' => 'Humans', 'suspect' => 'Suspected bots', 'bots' => 'Bots'];

    /**
     * @param  array<string, mixed>  $report  From Report::make().
     * @return array{key: string, kind: string, label: string, bucket: ?string, unmatched: ?string}
     *                                        kind is all, bucket, category or bot; bucket is the colour it's drawn in.
     */
    public static function resolve(?string $show, ?string $typed, array $report): array
    {
        $typed = trim((string) $typed);

        if ($typed !== '') {
            $key = self::keyFor($typed, $report);

            if ($key !== null) {
                return self::make($key, $report) + ['unmatched' => null];
            }
        }

        return (self::make((string) $show, $report) ?? self::make('all', $report))
            + ['unmatched' => $typed !== '' ? mb_substr($typed, 0, 100) : null];
    }

    /**
     * Page requests the filter covers on one day of Report's series.
     *
     * @param  array<string, mixed>  $point
     * @param  array{kind: string, key: string, bucket: ?string}  $filter
     */
    public static function value(array $point, array $filter): int
    {
        return match ($filter['kind']) {
            'all' => $point['people'] + $point['suspect'] + $point['bots'],
            'bucket' => (int) $point[$filter['key']],
            'category' => (int) ($point['c'][$filter['key']] ?? 0),
            'bot' => (int) ($point['b'][substr($filter['key'], 4)] ?? 0),
            default => 0,
        };
    }

    /**
     * Options for the chart's combobox, grouped: all traffic and its three
     * groups, then each type of bot followed by the bots of that type seen in
     * the period, busiest first. kind tells the view how to draw a row: a type
     * as a heading, still selectable, and a bot indented under it.
     *
     * @param  array<string, mixed>  $report
     * @return list<array{value: string, label: string, kind: string}>
     */
    public static function options(array $report): array
    {
        $options = [['value' => 'all', 'label' => 'All traffic', 'kind' => 'group']];

        foreach (self::BUCKETS as $key => $label) {
            $options[] = ['value' => $key, 'label' => $label, 'kind' => 'group'];
        }

        $byType = [];

        foreach ($report['bot_list'] ?? [] as $bot) {
            $byType[$bot['category']][] = (string) $bot['name'];
        }

        foreach (Category::keys() as $category) {
            if (! Category::isBot($category)) {
                continue;
            }

            $options[] = ['value' => $category, 'label' => Category::label($category), 'kind' => 'type'];

            foreach ($byType[$category] ?? [] as $name) {
                $options[] = ['value' => 'bot:' . $name, 'label' => $name, 'kind' => 'bot'];
            }
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{key: string, kind: string, label: string, bucket: ?string}|null
     */
    private static function make(string $key, array $report): ?array
    {
        if ($key === 'all') {
            return ['key' => 'all', 'kind' => 'all', 'label' => 'All', 'bucket' => null];
        }

        if (isset(self::BUCKETS[$key])) {
            return ['key' => $key, 'kind' => 'bucket', 'label' => self::BUCKETS[$key], 'bucket' => $key];
        }

        if (in_array($key, Category::keys(), true) && Category::isBot($key)) {
            return ['key' => $key, 'kind' => 'category', 'label' => Category::label($key), 'bucket' => 'bots'];
        }

        // Only a bot the catalogue knows or that visited in the period, so a
        // link can't put arbitrary text in the report's heading.
        if (str_starts_with($key, 'bot:')) {
            $name = substr($key, 4);

            if ($name !== '' && in_array($name, self::botNames($report), true)) {
                return ['key' => $key, 'kind' => 'bot', 'label' => $name, 'bucket' => 'bots'];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private static function keyFor(string $typed, array $report): ?string
    {
        $typed = mb_strtolower($typed);

        if ($typed === 'all') {
            return 'all';
        }

        // Humans and Suspected bots are categories too; they map to the same key.
        foreach (self::BUCKETS + array_map(fn ($c) => $c['label'], Category::ALL) as $key => $label) {
            if (mb_strtolower($label) === $typed) {
                return $key;
            }
        }

        foreach (self::botNames($report) as $name) {
            if (mb_strtolower($name) === $typed) {
                return 'bot:' . $name;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<string>
     */
    private static function botNames(array $report): array
    {
        return array_values(array_unique(array_merge(
            array_column($report['bot_list'] ?? [], 'name'),
            array_column(Catalogue::entries(), 'name'),
        )));
    }
}
