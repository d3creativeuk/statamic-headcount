<?php

namespace D3Creative\Headcount\Console\Commands;

use D3Creative\Headcount\Reports\NginxRules;
use Illuminate\Console\Command;

class NginxRulesCommand extends Command
{
    protected $signature = 'headcount:nginx-rules
        {--days=30 : How many days of missing pages to base the rules on}
        {--min=3 : Leave out anything requested fewer times than this}';

    protected $description = 'Suggest NGINX rules that block paths bots ask for that don\'t exist on this site';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $analysis = NginxRules::forPeriod($days, null, max(1, (int) $this->option('min')));

        if ($analysis['paths'] === []) {
            $this->components->info("No bots asked for missing pages in the last {$days} days.");

            return self::SUCCESS;
        }

        if (! $analysis['checked']) {
            $this->components->error('This site\'s pages couldn\'t be loaded to check the rules against, so none is suggested. The error is in your Laravel log.');

            return self::FAILURE;
        }

        if ($analysis['rules'] === null) {
            $this->components->warn('Bots asked for missing pages, but none often enough, or safely enough, to suggest a rule.');

            return self::SUCCESS;
        }

        // Plain output, so it can be piped straight into a file to review.
        $this->line($analysis['rules']);

        return self::SUCCESS;
    }
}
