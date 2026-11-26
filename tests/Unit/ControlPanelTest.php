<?php

namespace D3Creative\BotsVsPeople\Tests\Unit;

use D3Creative\BotsVsPeople\Ingest\Buffer;
use D3Creative\BotsVsPeople\Ingest\LogImporter;
use D3Creative\BotsVsPeople\ServiceProvider;
use D3Creative\BotsVsPeople\Storage\DayStore;
use D3Creative\BotsVsPeople\Tests\TestCase;
use D3Creative\BotsVsPeople\Widgets\BotsVsPeopleWidget;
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
        $data = app()->getProvider(ServiceProvider::class)->utilityData(Request::create('/cp/utilities/bots-vs-people', 'GET', $query));

        return (string) view('bots-vs-people::utilities.bots-vs-people', $data);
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
        $utility = Utility::find('bots-vs-people');

        $this->assertNotNull($utility);
        $this->assertSame('Bots vs People', $utility->title());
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
        $this->assertStringContainsString('/services/statamic-maintenance', $html);
        $this->assertStringContainsString('What AI crawlers read', $html);
        $this->assertStringContainsString('<caption', $html);
        $this->assertMatchesRegularExpression('#<a href="[^"]*days=7"\s+aria-current="page"#', $html);
    }

    public function test_visitor_supplied_text_is_escaped_and_never_compiled_by_vue(): void
    {
        $this->importSample();

        $html = $this->utility(['days' => 7]);

        $this->assertStringNotContainsString('<script>x</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);

        // Everything the addon prints sits inside the v-pre root.
        $inner = substr($html, strpos($html, '<main id="stub-layout">') + 23);
        $this->assertStringStartsWith('<div v-pre', ltrim($inner));
    }

    public function test_an_unknown_period_falls_back_to_30_days(): void
    {
        $data = app()->getProvider(ServiceProvider::class)->utilityData(Request::create('/', 'GET', ['days' => '9999']));

        $this->assertSame(30, $data['report']['days']);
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

        $this->assertSame('', (new BotsVsPeopleWidget)->html());
    }

    public function test_the_widget_renders_for_a_super(): void
    {
        $this->importSample();
        $this->actingAs(User::make()->email('super@example.test')->makeSuper());

        $html = (new BotsVsPeopleWidget)->html();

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
        $this->assertContains('bots-vs-people:aggregate', $middleware);
        $this->assertNotContains('bots-vs-people:import', $middleware);
        $this->assertContains('bots-vs-people:prune', $middleware);
        $this->assertContains('bots-vs-people:ranges', $middleware);

        config(['bots-vs-people.source' => 'log', 'bots-vs-people.verify.enabled' => false]);
        $log = $commands();
        $this->assertContains('bots-vs-people:import', $log);
        $this->assertNotContains('bots-vs-people:aggregate', $log);
        $this->assertNotContains('bots-vs-people:ranges', $log);

        config(['bots-vs-people.enabled' => false]);
        $this->assertSame([], $commands());
    }

    public function test_prune_deletes_old_days_and_drops_finished_visitor_lists(): void
    {
        config(['bots-vs-people.retention_days' => 30]);

        foreach (['2026-09-01', '2026-11-01', '2026-11-20', '2026-11-21'] as $date) {
            DayStore::update($date, fn ($day) => ['vmap' => ['abc' => 1]] + $day);
        }

        $this->artisan('bots-vs-people:prune')->assertSuccessful();

        $this->assertSame(['2026-11-01', '2026-11-20', '2026-11-21'], DayStore::dates());
        $this->assertArrayNotHasKey('vmap', DayStore::read('2026-11-01'));
        $this->assertArrayHasKey('vmap', DayStore::read('2026-11-20'), 'yesterday can still change');
        $this->assertArrayHasKey('vmap', DayStore::read('2026-11-21'));
    }

    public function test_the_report_command(): void
    {
        $this->importSample();

        $this->artisan('bots-vs-people:report', ['--days' => 7])
            ->expectsOutputToContain('People 33.3%')
            ->assertSuccessful();
    }

    public function test_import_without_logs_explains_the_setting(): void
    {
        $this->artisan('bots-vs-people:import')
            ->expectsOutputToContain('BOTS_VS_PEOPLE_LOG_PATHS')
            ->assertFailed();
    }
}
