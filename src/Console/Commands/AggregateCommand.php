<?php

namespace D3Creative\BotsVsPeople\Console\Commands;

use D3Creative\BotsVsPeople\Storage\Aggregator;
use Illuminate\Console\Command;

class AggregateCommand extends Command
{
    protected $signature = 'bots-vs-people:aggregate';

    protected $description = 'Count the requests the middleware has recorded since the last run';

    public function handle(): int
    {
        $counted = Aggregator::make()->flushBuffer();

        $this->components->info($counted === 1 ? 'Counted 1 request.' : "Counted {$counted} requests.");

        return self::SUCCESS;
    }
}
