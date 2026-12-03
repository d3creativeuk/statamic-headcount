<?php

namespace D3Creative\Headcount;

use D3Creative\Headcount\Console\Commands\AggregateCommand;
use D3Creative\Headcount\Console\Commands\ImportCommand;
use D3Creative\Headcount\Console\Commands\NginxRulesCommand;
use D3Creative\Headcount\Console\Commands\PruneCommand;
use D3Creative\Headcount\Console\Commands\RefreshRangesCommand;
use D3Creative\Headcount\Console\Commands\ReportCommand;
use D3Creative\Headcount\Http\Middleware\RecordRequest;
use D3Creative\Headcount\Ingest\Buffer;
use D3Creative\Headcount\Reports\ChartFilter;
use D3Creative\Headcount\Reports\NginxRules;
use D3Creative\Headcount\Reports\Report;
use D3Creative\Headcount\Reports\Status;
use D3Creative\Headcount\Storage\Aggregator;
use D3Creative\Headcount\Verification\IpRanges;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Statamic\Facades\Utility;
use Statamic\Providers\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{
    protected $widgets = [
        Widgets\HeadcountWidget::class,
    ];

    /**
     * Plain CSS for the hover tooltips, the one thing inline styles can't do.
     * Published to public/vendor/statamic-headcount by statamic:install, which
     * a Statamic site runs after every Composer install or update.
     */
    protected $stylesheets = [
        __DIR__ . '/../resources/css/headcount.css',
    ];

    /**
     * Below this size the utility counts what's buffered before showing the
     * report, so it's current even on a site without the scheduler. Larger
     * buffers are left to the scheduler rather than slowing the page.
     */
    private const INLINE_FLUSH_BYTES = 2 * 1024 * 1024;

    /** The utility's tabs, the first open by default. */
    public const TABS = ['overview', 'traffic', 'pages', 'bots', 'missing'];

    public function register(): void
    {
        parent::register();

        $this->mergeConfigFrom(__DIR__ . '/../config/headcount.php', 'headcount');
    }

    public function bootAddon(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'headcount');

        $this->publishes([
            __DIR__ . '/../config/headcount.php' => config_path('headcount.php'),
        ], 'headcount-config');

        // Every front-end request runs through the web group, and Statamic's
        // half-measure static cache answers inside it. RecordRequest does its
        // work in terminate(), which Laravel calls even when the cache
        // answered first, after the response has gone to the browser.
        $this->app['router']->pushMiddlewareToGroup('web', RecordRequest::class);

        Utility::extend(function () {
            Utility::register(
                Utility::make('headcount')
                    ->title('Headcount')
                    ->navTitle('Headcount')
                    ->icon('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="8" height="8" rx="2"/><path d="M7 8V5.5M5.5 11.5h.01M8.5 11.5h.01"/><circle cx="17" cy="9" r="2.5"/><path d="M13 19c0-2.2 1.8-4 4-4s4 1.8 4 4"/></svg>')
                    ->description('Bots vs Humans. How much of your traffic is people and how much is bots, and what the AI crawlers read.')
                    ->view('headcount::utilities.headcount', fn ($request) => $this->utilityData($request))
            );
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                AggregateCommand::class,
                ImportCommand::class,
                PruneCommand::class,
                RefreshRangesCommand::class,
                ReportCommand::class,
                NginxRulesCommand::class,
            ]);

            $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $this->registerSchedule($schedule));
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function utilityData(?Request $request = null): array
    {
        $days = (int) ($request?->query('days') ?? 30);
        $days = in_array($days, Report::PERIODS, true) ? $days : 30;

        if (RecordRequest::configuredForMiddleware()) {
            $size = Buffer::size();

            if ($size > 0 && $size <= self::INLINE_FLUSH_BYTES) {
                try {
                    Aggregator::make()->flushBuffer();
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        $report = Report::make($days);

        // What the daily chart shows: ?show= from a link or the combobox, or
        // ?type=, a label or bot name written into a link by hand.
        $filter = ChartFilter::resolve(
            is_string($show = $request?->query('show')) ? $show : 'all',
            is_string($type = $request?->query('type')) ? $type : null,
            $report,
        );

        // Which tab is open under the chart. Missing pages reads every entry
        // and term, so it's only worked out when its tab is the one open.
        $tab = $request?->query('tab');
        $tab = in_array($tab, self::TABS, true) ? $tab : self::TABS[0];

        return [
            'report' => $report,
            'tab' => $tab,
            'missing' => $tab === 'missing' ? $this->missingPages($days) : null,
            'status' => Status::get(),
            'periods' => Report::PERIODS,
            'show' => $filter['key'],
            'filter' => $filter,
            'filterOptions' => ChartFilter::options($report),
            'branded' => filter_var(config('headcount.branding.enabled', true), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * Missing pages and suggested NGINX rules. Reads every entry and term to
     * protect real sections, so a failure there is reported and the section
     * left out, rather than breaking the page.
     *
     * @return array<string, mixed>|null
     */
    protected function missingPages(int $days): ?array
    {
        try {
            return NginxRules::forPeriod($days);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * The addon's scheduled tasks. The host only needs Laravel's usual
     * `* * * * * php artisan schedule:run`. Anything thrown here would stop
     * every artisan command on the host, not just ours, so it's reported and
     * swallowed. Explicit overlap expiries, so a run killed mid-task (deploy,
     * reboot) doesn't skip the task for Laravel's default 24 hours.
     */
    public function registerSchedule(Schedule $schedule): void
    {
        try {
            if (! filter_var(config('headcount.enabled', true), FILTER_VALIDATE_BOOLEAN)) {
                return;
            }

            if (config('headcount.source', 'middleware') === 'log') {
                $schedule->command('headcount:import')
                    ->cron((string) config('headcount.log.schedule', '*/10 * * * *'))
                    ->onOneServer()
                    ->withoutOverlapping(30);
            } else {
                // A cheap size check, so the scheduler doesn't boot a whole
                // artisan process every five minutes for nothing.
                $schedule->command('headcount:aggregate')
                    ->everyFiveMinutes()
                    ->when(fn () => Buffer::size() > 0)
                    ->withoutOverlapping(30);
            }

            $schedule->command('headcount:prune')->dailyAt('03:17')->onOneServer()->withoutOverlapping(30);

            if (IpRanges::enabled()) {
                $schedule->command('headcount:ranges')
                    ->dailyAt('04:23')
                    ->when(fn () => IpRanges::isStale())
                    ->onOneServer()
                    ->withoutOverlapping(30);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
