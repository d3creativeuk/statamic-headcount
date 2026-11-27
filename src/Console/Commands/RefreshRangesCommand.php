<?php

namespace D3Creative\Headcount\Console\Commands;

use D3Creative\Headcount\Verification\IpRanges;
use Illuminate\Console\Command;

class RefreshRangesCommand extends Command
{
    protected $signature = 'headcount:ranges';

    protected $description = 'Download the IP ranges Google, Bing, Apple, OpenAI and Perplexity publish for their bots';

    public function handle(): int
    {
        if (! IpRanges::enabled()) {
            $this->components->warn('Bot verification is switched off (HEADCOUNT_VERIFY=false).');

            return self::SUCCESS;
        }

        $result = IpRanges::refresh();

        if ($result['updated'] !== []) {
            $this->components->info('Updated: ' . implode(', ', $result['updated']));
        }

        foreach ($result['failed'] as $key => $error) {
            $this->components->warn("{$key}: {$error}");
        }

        return $result['updated'] === [] && $result['failed'] !== [] ? self::FAILURE : self::SUCCESS;
    }
}
