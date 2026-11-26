<?php

namespace D3Creative\BotsVsPeople\Console\Commands;

use D3Creative\BotsVsPeople\Verification\IpRanges;
use Illuminate\Console\Command;

class RefreshRangesCommand extends Command
{
    protected $signature = 'bots-vs-people:ranges';

    protected $description = 'Download the IP ranges Google, Bing, Apple, OpenAI and Perplexity publish for their bots';

    public function handle(): int
    {
        if (! IpRanges::enabled()) {
            $this->components->warn('Bot verification is switched off (BOTS_VS_PEOPLE_VERIFY=false).');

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
