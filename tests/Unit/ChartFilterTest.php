<?php

namespace D3Creative\Headcount\Tests\Unit;

use D3Creative\Headcount\Reports\ChartFilter;
use D3Creative\Headcount\Tests\TestCase;

class ChartFilterTest extends TestCase
{
    private const REPORT = [
        'bot_list' => [
            ['name' => 'GPTBot', 'category' => 'ai'],
            ['name' => 'Some Crawler', 'category' => 'other'],
        ],
    ];

    private const POINT = [
        'people' => 5, 'suspect' => 1, 'bots' => 9,
        'c' => ['people' => 5, 'suspect' => 1, 'ai' => 7, 'seo' => 2],
        'b' => ['GPTBot' => 4, 'Some Crawler' => 3],
    ];

    public function test_links_pick_a_group_a_type_of_bot_or_a_bot(): void
    {
        $this->assertSame('bucket', ChartFilter::resolve('people', null, self::REPORT)['kind']);
        $this->assertSame(['key' => 'ai', 'kind' => 'category', 'label' => 'AI crawlers', 'bucket' => 'bots', 'unmatched' => null], ChartFilter::resolve('ai', null, self::REPORT));
        $this->assertSame('GPTBot', ChartFilter::resolve('bot:GPTBot', null, self::REPORT)['label']);
    }

    public function test_typed_text_matches_labels_and_bot_names_in_any_case(): void
    {
        $this->assertSame('seo', ChartFilter::resolve('all', '  seo tools ', self::REPORT)['key']);
        $this->assertSame('people', ChartFilter::resolve('all', 'Humans', self::REPORT)['key']);
        $this->assertSame('bot:Some Crawler', ChartFilter::resolve('all', 'some crawler', self::REPORT)['key']);
        // A catalogue bot that didn't visit in the period can still be picked.
        $this->assertSame('bot:ClaudeBot', ChartFilter::resolve('all', 'claudebot', self::REPORT)['key']);
    }

    public function test_typed_text_that_matches_nothing_keeps_the_current_filter_and_says_so(): void
    {
        $filter = ChartFilter::resolve('ai', 'nonsense', self::REPORT);

        $this->assertSame('ai', $filter['key']);
        $this->assertSame('nonsense', $filter['unmatched']);
    }

    public function test_a_link_cannot_name_a_bot_that_is_neither_known_nor_seen(): void
    {
        $this->assertSame('all', ChartFilter::resolve('bot:<b>Call us</b>', null, self::REPORT)['key']);
        $this->assertSame('all', ChartFilter::resolve('nonsense', null, self::REPORT)['key']);
    }

    public function test_value_is_the_days_page_requests_for_the_filter(): void
    {
        $value = fn ($show) => ChartFilter::value(self::POINT, ChartFilter::resolve($show, null, self::REPORT));

        $this->assertSame(15, $value('all'));
        $this->assertSame(9, $value('bots'));
        $this->assertSame(7, $value('ai'));
        $this->assertSame(0, $value('scanner'));
        $this->assertSame(3, $value('bot:Some Crawler'));
    }

    public function test_options_put_each_bot_under_its_type(): void
    {
        $options = ChartFilter::options(self::REPORT);
        $values = array_column($options, 'value');

        $this->assertSame(['all', 'people', 'suspect', 'bots', 'search', 'ai', 'bot:GPTBot', 'seo'], array_slice($values, 0, 8));
        $this->assertSame(['value' => 'bot:GPTBot', 'label' => 'GPTBot', 'kind' => 'bot'], $options[6]);
        $this->assertSame('type', $options[5]['kind']);
        // Other bots come last, with theirs under them.
        $this->assertSame(['other', 'bot:Some Crawler'], array_slice($values, -2));

        // Every option's value resolves back to itself.
        foreach ($options as $option) {
            $this->assertSame($option['value'], ChartFilter::resolve($option['value'], null, self::REPORT)['key']);
        }
    }
}
