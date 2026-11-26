<?php

namespace D3Creative\BotsVsPeople\Reports;

use D3Creative\BotsVsPeople\Ingest\Buffer;
use D3Creative\BotsVsPeople\Storage\DayStore;
use D3Creative\BotsVsPeople\Support\State;
use D3Creative\BotsVsPeople\Verification\IpRanges;

/**
 * How recording is set up and whether it's working, as plain-English
 * notices for the Control Panel.
 */
final class Status
{
    /**
     * @return array<string, mixed>
     */
    public static function get(): array
    {
        $state = State::all();
        $source = (string) config('bots-vs-people.source', 'middleware');
        $enabled = filter_var(config('bots-vs-people.enabled', true), FILTER_VALIDATE_BOOLEAN);
        $ranges = IpRanges::data();
        $dates = DayStore::dates();
        $notices = [];

        if (! $enabled) {
            $notices[] = ['level' => 'info', 'text' => 'Recording is switched off (BOTS_VS_PEOPLE_ENABLED=false). The figures below are from before it was.'];
        }

        if (! in_array($source, ['middleware', 'log'], true)) {
            $notices[] = ['level' => 'error', 'text' => "BOTS_VS_PEOPLE_SOURCE is \"{$source}\". Set it to middleware or log. Nothing is being recorded."];
        }

        if ($enabled && $source === 'middleware' && config('statamic.static_caching.strategy') === 'full') {
            $notices[] = ['level' => 'warning', 'text' => 'This site uses full static caching, so your web server answers most page requests without PHP and they aren\'t counted. Switch to the log source to count them (see the README).'];
        }

        if ($enabled && $source === 'log') {
            $paths = (array) config('bots-vs-people.log.paths', []);

            if ($paths === []) {
                $notices[] = ['level' => 'error', 'text' => 'The log source is selected but no log is set. Add BOTS_VS_PEOPLE_LOG_PATHS to your .env.'];
            }

            foreach ((array) ($state['logs'] ?? []) as $path => $log) {
                if (! empty($log['error']) && in_array($path, $paths, true)) {
                    $notices[] = ['level' => 'error', 'text' => (string) $log['error']];
                }
            }

            if ($paths !== [] && ! empty($state['last_import']) && $state['last_import'] < time() - 3600) {
                $notices[] = ['level' => 'warning', 'text' => 'The log hasn\'t been read for over an hour. Check the scheduler is running (php artisan schedule:run every minute).'];
            }
        }

        $bufferBytes = Buffer::size();

        if (is_file(Buffer::fullMarker())) {
            $notices[] = ['level' => 'error', 'text' => 'Recording paused because the buffer is full. The scheduler counts it every five minutes, so it doesn\'t look like the scheduler is running.'];
        } elseif ($enabled && $source === 'middleware' && $bufferBytes > 0 && ! empty($state['last_aggregate']) && $state['last_aggregate'] < time() - 3600) {
            $notices[] = ['level' => 'warning', 'text' => 'Requests haven\'t been counted for over an hour. Check the scheduler is running (php artisan schedule:run every minute).'];
        }

        if (IpRanges::enabled() && ! empty($ranges['errors'])) {
            $notices[] = ['level' => 'info', 'text' => 'Some bot IP lists couldn\'t be downloaded ('.implode(', ', array_keys($ranges['errors'])).'), so those bots show as unverified until the next try.'];
        }

        return [
            'enabled' => $enabled,
            'source' => $source,
            'buffer_bytes' => $bufferBytes,
            'last_aggregate' => $state['last_aggregate'] ?? null,
            'last_import' => $state['last_import'] ?? null,
            'first_date' => $dates[0] ?? null,
            'ranges_fetched_at' => $ranges['fetched_at'] ?? null,
            'verify' => IpRanges::enabled(),
            'notices' => $notices,
        ];
    }
}
