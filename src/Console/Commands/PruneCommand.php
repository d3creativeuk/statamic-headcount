<?php

namespace D3Creative\BotsVsPeople\Console\Commands;

use Carbon\CarbonImmutable;
use D3Creative\BotsVsPeople\Storage\DayStore;
use Illuminate\Console\Command;

class PruneCommand extends Command
{
    protected $signature = 'bots-vs-people:prune';

    protected $description = 'Delete days older than the retention period, and drop visitor hashes from days that are finished';

    public function handle(): int
    {
        $today = CarbonImmutable::now((string) config('app.timezone', 'UTC'))->startOfDay();
        $keep = max(1, (int) config('bots-vs-people.retention_days', 90));
        $oldest = $today->subDays($keep - 1)->toDateString();

        // A request can still arrive for yesterday (the log is read a few
        // minutes behind), so keep its visitor list one more day.
        $finished = $today->subDay()->toDateString();

        $deleted = 0;
        $compacted = 0;

        foreach (DayStore::dates() as $date) {
            if ($date < $oldest) {
                DayStore::delete($date);
                $deleted++;

                continue;
            }

            if ($date < $finished && ! empty(DayStore::read($date)['vmap'])) {
                DayStore::update($date, function (array $day) {
                    unset($day['vmap']);

                    return $day;
                });
                $compacted++;
            }
        }

        $this->components->info("Deleted {$deleted} old days, tidied {$compacted}.");

        return self::SUCCESS;
    }
}
