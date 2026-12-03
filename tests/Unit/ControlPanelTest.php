<?php

namespace D3Creative\Headcount\Tests\Unit;

use D3Creative\Headcount\Ingest\Buffer;
use D3Creative\Headcount\Ingest\LogImporter;
use D3Creative\Headcount\ServiceProvider;
use D3Creative\Headcount\Storage\DayStore;
use D3Creative\Headcount\Tests\TestCase;
use D3Creative\Headcount\View\Tooltip;
use D3Creative\Headcount\Widgets\HeadcountWidget;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Statamic\Facades\User;
use Statamic\Facades\Utility;

/**
 * Renders the utility and widget against a stub statamic::layout, so a
 * Blade error, an unescaped value or a broken Vue template shows up here
 * rather than in someone's Control Panel.
 */
class ControlPanelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app['view']->prependNamespace('statamic', __DIR__ . '/../Fixtures/views');
        $this->travelTo('2026-11-21 15:00:00');
    }

    private function utility(array $query = []): string
    {
        $data = app()->getProvider(ServiceProvider::class)->utilityData(Request::create('/cp/utilities/headcount', 'GET', $query));

        return (string) view('headcount::utilities.headcount', $data);
    }

    private function importSample(): void
    {
        $lines = [
            '198.51.100.1 - - [20/Nov/2026:12:00:00 +0000] "GET / HTTP/2.0" 200 5 "-" "' . self::IPHONE . '"',
            '198.51.100.1 - - [20/Nov/2026:12:00:01 +0000] "GET /site.css HTTP/2.0" 200 5 "-" "' . self::IPHONE . '"',
            '198.51.100.4 - - [20/Nov/2026:12:00:00 +0000] "GET /services/statamic-maintenance HTTP/1.1" 200 5 "-" "' . self::GPTBOT . '"',
            // A bot trying to get its path run as a Vue template or HTML.
            '198.51.100.8 - - [20/Nov/2026:12:00:00 +0000] "GET /{{constructor.constructor(\'alert(1)\')()}}<script>x</script> HTTP/1.1" 404 5 "-" "EvilBot/1.0 (+https://evil.example)"',
        ];

        $file = $this->storage . '/sample.log';
        file_put_contents($file, implode("\n", $lines) . "\n");
        LogImporter::make()->importFile($file);
    }

    public function test_the_utility_is_registered(): void
    {
        $utility = Utility::find('headcount');

        $this->assertNotNull($utility);
        $this->assertSame('Headcount', $utility->title());
    }

    public function test_the_utility_explains_what_to_do_when_nothing_is_recorded(): void
    {
        $html = $this->utility();

        $this->assertStringContainsString('Nothing recorded yet', $html);
        $this->assertStringContainsString('php artisan schedule:run', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
    }

    public function test_the_utility_renders_a_report(): void
    {
        $this->importSample();

        $html = $this->utility(['days' => 7]);

        $this->assertStringContainsString('Who requested your pages', $html);
        $this->assertStringContainsString('GPTBot', $html);
        // The chart's numbers appear on hover, so the same numbers are a
        // link away for keyboard and touch users. The chart is aria-hidden,
        // so the table is also what a screen reader gets.
        $this->assertMatchesRegularExpression('#<summary[^>]*>Show as a table</summary>#', $html);
        $this->assertStringContainsString('<caption', $html);
        $this->assertMatchesRegularExpression('#<a href="[^"]*days=7"\s+aria-current="page"#', $html);

        $pages = $this->utility(['days' => 7, 'tab' => 'pages']);
        $this->assertStringContainsString('/services/statamic-maintenance', $pages);
        $this->assertStringContainsString('What AI crawlers read', $pages);
    }

    public function test_visitor_supplied_text_is_escaped_and_never_compiled_by_vue(): void
    {
        $this->importSample();

        // The sample's script path is in the tables on these tabs.
        foreach (['traffic', 'bots'] as $tab) {
            $html = $this->utility(['days' => 7, 'tab' => $tab]);

            $this->assertStringNotContainsString('<script>x</script>', $html);
            $this->assertStringContainsString('&lt;script&gt;', $html, "Tab: {$tab}");
            $this->assertOnlyTheComboboxIsCompiled($html, chart: false);
        }

        $this->assertOnlyTheComboboxIsCompiled($this->utility(['days' => 7]));
    }

    public function test_only_the_combobox_is_compiled_whatever_the_filter(): void
    {
        $this->importSample();

        $this->assertOnlyTheComboboxIsCompiled($this->utility(['days' => 7, 'show' => 'bot:GPTBot']));
        $this->assertOnlyTheComboboxIsCompiled($this->utility(['days' => 7, 'type' => '{{ 7*7 }}']));
        $this->assertOnlyTheComboboxIsCompiled($this->utility(['days' => 90]));
        $this->assertOnlyTheComboboxIsCompiled($this->utility(['days' => 90, 'show' => 'x']));
        // The chart is on the Overview tab; the others compile only the tabs.
        foreach (['traffic', 'pages', 'bots', 'missing'] as $tab) {
            $this->assertOnlyTheComboboxIsCompiled($this->utility(['days' => 7, 'tab' => $tab]), chart: false);
        }
    }

    public function test_each_tab_shows_its_own_sections_and_links_keep_the_tab(): void
    {
        $this->importSample();

        // Overview opens by default, with the headline split and the chart only.
        $overview = $this->utility(['days' => 7]);
        $this->assertStringContainsString('model-value="overview"', $overview);
        $this->assertStringContainsString('Who requested your pages', $overview);
        $this->assertStringContainsString('Page requests per day', $overview);
        $this->assertStringNotContainsString('By type of traffic', $overview);
        $this->assertStringNotContainsString('What AI crawlers read', $overview);
        $this->assertStringNotContainsString('Bots by name', $overview);
        // Links from Overview don't name the tab, since it's the default.
        $this->assertMatchesRegularExpression('#<a href="[^"]*days=30"#', $overview);

        $traffic = $this->utility(['days' => 7, 'tab' => 'traffic']);
        $this->assertStringContainsString('By type of traffic', $traffic);
        $this->assertStringNotContainsString('What AI crawlers read', $traffic);
        $this->assertStringNotContainsString('Who requested your pages', $traffic);
        $this->assertStringNotContainsString('Page requests per day', $traffic);

        $pages = $this->utility(['days' => 7, 'tab' => 'pages']);
        $this->assertStringContainsString('What AI crawlers read', $pages);
        $this->assertStringContainsString('What humans read', $pages);
        $this->assertStringNotContainsString('By type of traffic', $pages);

        $bots = $this->utility(['days' => 7, 'tab' => 'bots']);
        $this->assertStringContainsString('Bots by name', $bots);
        $this->assertStringNotContainsString('By type of traffic', $bots);
        $this->assertStringNotContainsString('Who requested your pages', $bots);
        $this->assertStringNotContainsString('Page requests per day', $bots);
        // The period links keep the open tab.
        $this->assertMatchesRegularExpression('#<a href="[^"]*days=30&amp;tab=bots"#', $bots);

        $missing = $this->utility(['days' => 7, 'tab' => 'missing']);
        $this->assertStringContainsString('Missing pages bots asked for', $missing);

        $this->assertStringContainsString('model-value="overview"', $this->utility(['days' => 7, 'tab' => 'nonsense']));
    }

    public function test_with_nothing_recorded_everything_is_in_v_pre(): void
    {
        $html = $this->utility();
        $dom = $this->compiledPart($html);

        $this->assertSame(0, $dom->getElementsByTagName('ui-combobox')->length);
        $this->assertSame('', trim($dom->textContent));
    }

    /**
     * Vue compiles whatever isn't inside a v-pre block. That part must be
     * containers, the tabs and, on the Traffic tab, the chart's fixed heading
     * and its combobox, whose options, names and handlers are attributes,
     * which Vue never interpolates.
     */
    private function assertOnlyTheComboboxIsCompiled(string $html, bool $chart = true): void
    {
        $dom = $this->compiledPart($html);

        $this->assertSame($chart ? 1 : 0, $dom->getElementsByTagName('ui-combobox')->length);
        $this->assertSame($chart ? 'Page requests per day' : '', trim(preg_replace('/\s+/', ' ', $dom->textContent)));

        $tags = [];
        foreach ($dom->getElementsByTagName('*') as $element) {
            $tags[$element->tagName] = true;
        }
        $this->assertEqualsCanonicalizing(
            array_merge(
                ['main', 'div', 'ui-tabs', 'ui-tab-list', 'ui-tab-trigger', 'ui-tab-content'],
                $chart ? ['section', 'h2', 'ui-combobox', 'template', 'span'] : [],
            ),
            array_keys($tags),
        );

        // The option slot shows labels with v-text, never a mustache.
        $this->assertStringNotContainsString('{{', $dom->saveHTML());
        foreach ((new \DOMXPath($dom))->query('//ui-combobox//span') as $span) {
            $this->assertSame('option.label', $span->getAttribute('v-text'));
        }
    }

    /** The addon's output with every v-pre block taken out. */
    private function compiledPart(string $html): \DOMDocument
    {
        $inner = substr($html, strpos($html, '<main id="stub-layout">'));
        $inner = substr($inner, 0, strpos($inner, '</main>') + 7);

        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8">' . $inner, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        foreach (iterator_to_array((new \DOMXPath($dom))->query('//*[@v-pre]')) as $element) {
            $element->parentNode?->removeChild($element);
        }

        return $dom;
    }

    public function test_an_unknown_period_falls_back_to_30_days(): void
    {
        $data = app()->getProvider(ServiceProvider::class)->utilityData(Request::create('/', 'GET', ['days' => '9999']));

        $this->assertSame(30, $data['report']['days']);
    }

    public function test_each_chart_segment_has_its_own_numbers_on_hover(): void
    {
        $this->importSample();

        $html = $this->utility(['days' => 7]);

        $this->assertStringContainsString('title="Fri 20 Nov: 1 human (33.3% of 3 page requests)"', $html);
        $this->assertStringContainsString('title="Fri 20 Nov: 2 bots (66.7% of 3 page requests)"', $html);
        $this->assertStringContainsString('title="Humans: 1 page request (33.3%)"', $html);
    }

    public function test_with_the_stylesheet_published_segments_get_instant_tips_instead_of_titles(): void
    {
        $this->importSample();
        $this->app->usePublicPath($this->storage . '/public');
        @mkdir(dirname(public_path(Tooltip::STYLESHEET)), 0777, true);
        copy(__DIR__ . '/../../resources/css/headcount.css', public_path(Tooltip::STYLESHEET));

        $html = $this->utility(['days' => 7]);

        $this->assertStringContainsString('data-headcount-tip="Fri 20 Nov: 2 bots (66.7% of 3 page requests)"', $html);
        // Humans open the share bar, so their tip opens inward from its start.
        $this->assertStringContainsString('data-headcount-tip="Humans: 1 page request (33.3%)" data-headcount-tip-align="start"', $html);
        // Not both, or the browser's own tooltip turns up a second later.
        $this->assertStringNotContainsString('title="Fri 20 Nov', $html);
        $this->assertStringNotContainsString('title="Humans', $html);
    }

    public function test_the_tooltip_stylesheet_is_registered_with_the_control_panel(): void
    {
        $styles = \Statamic\Statamic::availableStyles(Request::create('/cp'));

        $this->assertArrayHasKey('statamic-headcount', $styles);
        $this->assertStringStartsWith('headcount.css', $styles['statamic-headcount'][0]);
    }

    public function test_the_daily_chart_filters_by_type_of_traffic(): void
    {
        $this->importSample();

        $html = $this->utility(['days' => 7, 'show' => 'bots']);

        $this->assertStringContainsString('title="Fri 20 Nov: 2 bots', $html);
        $this->assertStringNotContainsString('title="Fri 20 Nov: 1 human', $html);
        $this->assertMatchesRegularExpression('#<a href="[^"]*days=7&amp;show=bots\#hc-daily"\s+aria-current="true"#', $html);
        // Humans, suspected bots and bots are always listed, so need no cross.
        $this->assertStringNotContainsString('data-headcount-clear', $html);
        // The period links keep the filter.
        $this->assertMatchesRegularExpression('#<a href="[^"]*days=30&amp;show=bots"#', $html);
    }

    public function test_the_search_box_shows_one_bot_and_adds_it_to_the_table(): void
    {
        $this->importSample();

        $html = $this->utility(['days' => 7, 'type' => 'gptbot']);

        $this->assertStringContainsString('title="Fri 20 Nov: 1 page request from GPTBot (33.3% of 3 page requests)"', $html);
        $this->assertStringNotContainsString('title="Fri 20 Nov: 1 human', $html);
        // GPTBot gets its own current chip, with a cross back to all traffic.
        $this->assertStringContainsString('<span aria-current="true">GPTBot</span>', $html);
        $this->assertMatchesRegularExpression('#<a href="[^"]*days=7\#hc-daily" data-headcount-clear\s+aria-label="Remove the GPTBot filter"#', $html);
        // The combobox gets every option as JSON in a bound attribute.
        $this->assertStringContainsString('{&quot;value&quot;:&quot;bot:GPTBot&quot;,&quot;label&quot;:&quot;GPTBot&quot;,&quot;kind&quot;:&quot;bot&quot;}', $html);
        $this->assertStringContainsString('model-value="bot:GPTBot"', $html);
        $this->assertMatchesRegularExpression('#<th scope="col"[^>]*>GPTBot</th>#', $html);
    }

    public function test_a_type_of_bot_with_nothing_in_the_period_says_so(): void
    {
        $this->importSample();

        $html = $this->utility(['days' => 7, 'show' => 'seo']);

        $this->assertStringContainsString('No page requests from SEO tools in these 7 days.', $html);
    }

    public function test_an_unknown_filter_shows_all_traffic(): void
    {
        $data = app()->getProvider(ServiceProvider::class)->utilityData(Request::create('/', 'GET', ['show' => '<script>']));

        $this->assertSame('all', $data['show']);
    }

    public function test_opening_the_utility_counts_a_small_buffer(): void
    {
        Buffer::append($this->hit('/hello', self::GPTBOT, time: strtotime('2026-11-21 14:00:00 UTC')));

        $this->utility();

        $this->assertSame(0, Buffer::size());
        $this->assertSame(1, DayStore::read('2026-11-21')['c']['ai']['p']);
    }

    public function test_the_widget_is_hidden_from_users_without_permission(): void
    {
        $this->actingAs(User::make()->email('editor@example.test'));

        $this->assertSame('', (new HeadcountWidget)->html());
    }

    public function test_the_widget_renders_for_a_super(): void
    {
        $this->importSample();
        $this->actingAs(User::make()->email('super@example.test')->makeSuper());

        $html = (new HeadcountWidget)->html();

        $this->assertStringContainsString('<div v-pre', $html);
        $this->assertStringContainsString('Top AI crawler: GPTBot', $html);
    }

    public function test_the_schedule_follows_the_source(): void
    {
        $commands = function (): array {
            $schedule = new Schedule;
            app()->getProvider(ServiceProvider::class)->registerSchedule($schedule);

            return array_map(fn ($event) => preg_replace('/^.*artisan.? /', '', $event->command), $schedule->events());
        };

        $middleware = $commands();
        $this->assertContains('headcount:aggregate', $middleware);
        $this->assertNotContains('headcount:import', $middleware);
        $this->assertContains('headcount:prune', $middleware);
        $this->assertContains('headcount:ranges', $middleware);

        config(['headcount.source' => 'log', 'headcount.verify.enabled' => false]);
        $log = $commands();
        $this->assertContains('headcount:import', $log);
        $this->assertNotContains('headcount:aggregate', $log);
        $this->assertNotContains('headcount:ranges', $log);

        config(['headcount.enabled' => false]);
        $this->assertSame([], $commands());
    }

    public function test_prune_deletes_old_days_and_drops_finished_visitor_lists(): void
    {
        config(['headcount.retention_days' => 30]);

        foreach (['2026-09-01', '2026-11-01', '2026-11-20', '2026-11-21'] as $date) {
            DayStore::update($date, fn ($day) => ['vmap' => ['abc' => 1]] + $day);
        }

        $this->artisan('headcount:prune')->assertSuccessful();

        $this->assertSame(['2026-11-01', '2026-11-20', '2026-11-21'], DayStore::dates());
        $this->assertArrayNotHasKey('vmap', DayStore::read('2026-11-01'));
        $this->assertArrayHasKey('vmap', DayStore::read('2026-11-20'), 'yesterday can still change');
        $this->assertArrayHasKey('vmap', DayStore::read('2026-11-21'));
    }

    public function test_the_report_command(): void
    {
        $this->importSample();

        $this->artisan('headcount:report', ['--days' => 7])
            ->expectsOutputToContain('Humans 33.3%')
            ->assertSuccessful();
    }

    public function test_import_without_logs_explains_the_setting(): void
    {
        $this->artisan('headcount:import')
            ->expectsOutputToContain('HEADCOUNT_LOG_PATHS')
            ->assertFailed();
    }
}
