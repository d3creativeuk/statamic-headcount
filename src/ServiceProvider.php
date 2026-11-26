<?php

namespace D3Creative\BotsVsPeople;

use D3Creative\BotsVsPeople\Console\Commands\AggregateCommand;
use D3Creative\BotsVsPeople\Console\Commands\ImportCommand;
use D3Creative\BotsVsPeople\Console\Commands\PruneCommand;
use D3Creative\BotsVsPeople\Console\Commands\RefreshRangesCommand;
use D3Creative\BotsVsPeople\Console\Commands\ReportCommand;
use D3Creative\BotsVsPeople\Http\Middleware\RecordRequest;
use D3Creative\BotsVsPeople\Ingest\Buffer;
use D3Creative\BotsVsPeople\Reports\Report;
use D3Creative\BotsVsPeople\Reports\Status;
use D3Creative\BotsVsPeople\Storage\Aggregator;
use D3Creative\BotsVsPeople\Verification\IpRanges;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Statamic\Facades\Utility;
use Statamic\Providers\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{
    protected $widgets = [
        Widgets\BotsVsPeopleWidget::class,
    ];

    /**
     * Below this size the utility counts what's buffered before showing the
     * report, so it's current even on a site without the scheduler. Larger
     * buffers are left to the scheduler rather than slowing the page.
     */
    private const INLINE_FLUSH_BYTES = 2 * 1024 * 1024;

    public function register(): void
    {
        parent::register();

        $this->mergeConfigFrom(__DIR__ . '/../config/bots-vs-people.php', 'bots-vs-people');
    }

    public function bootAddon(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'bots-vs-people');

        $this->publishes([
            __DIR__ . '/../config/bots-vs-people.php' => config_path('bots-vs-people.php'),
        ], 'bots-vs-people-config');

        // Every front-end request runs through the web group, and Statamic's
        // half-measure static cache answers inside it. RecordRequest does its
        // work in terminate(), which Laravel calls even when the cache
        // answered first, after the response has gone to the browser.
        $this->app['router']->pushMiddlewareToGroup('web', RecordRequest::class);

        Utility::extend(function () {
            Utility::register(
                Utility::make('bots-vs-people')
                    ->title('Bots vs People')
                    ->navTitle('Bots vs People')
                    ->icon('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="8" height="8" rx="2"/><path d="M7 8V5.5M5.5 11.5h.01M8.5 11.5h.01"/><circle cx="17" cy="9" r="2.5"/><path d="M13 19c0-2.2 1.8-4 4-4s4 1.8 4 4"/></svg>')
                    ->description('How much of your traffic is people and how much is bots, and what the AI crawlers read.')
                    ->view('bots-vs-people::utilities.bots-vs-people', fn ($request) => $this->utilityData($request))
            );
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                AggregateCommand::class,
                ImportCommand::class,
                PruneCommand::class,
                RefreshRangesCommand::class,
                ReportCommand::class,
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

        return [
            'report' => Report::make($days),
            'status' => Status::get(),
            'periods' => Report::PERIODS,
            'branded' => filter_var(config('bots-vs-people.branding.enabled', true), FILTER_VALIDATE_BOOLEAN),
        ];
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
            if (! filter_var(config('bots-vs-people.enabled', true), FILTER_VALIDATE_BOOLEAN)) {
                return;
            }

            if (config('bots-vs-people.source', 'middleware') === 'log') {
                $schedule->command('bots-vs-people:import')
                    ->cron((string) config('bots-vs-people.log.schedule', '*/10 * * * *'))
                    ->onOneServer()
                    ->withoutOverlapping(30);
            } else {
                // A cheap size check, so the scheduler doesn't boot a whole
                // artisan process every five minutes for nothing.
                $schedule->command('bots-vs-people:aggregate')
                    ->everyFiveMinutes()
                    ->when(fn () => Buffer::size() > 0)
                    ->withoutOverlapping(30);
            }

            $schedule->command('bots-vs-people:prune')->dailyAt('03:17')->onOneServer()->withoutOverlapping(30);

            if (IpRanges::enabled()) {
                $schedule->command('bots-vs-people:ranges')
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
