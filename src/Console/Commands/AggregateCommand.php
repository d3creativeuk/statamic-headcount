<?php

namespace D3Creative\Headcount\Console\Commands;

use D3Creative\Headcount\Storage\Aggregator;
use Illuminate\Console\Command;

class AggregateCommand extends Command
{
    protected $signature = 'headcount:aggregate';

    protected $description = 'Count the requests the middleware has recorded since the last run';

    public function handle(): int
    {
        $counted = Aggregator::make()->flushBuffer();

        $this->components->info($counted === 1 ? 'Counted 1 request.' : "Counted {$counted} requests.");

        return self::SUCCESS;
    }
}
