<?php

namespace D3Creative\BotsVsPeople\Console\Commands;

use D3Creative\BotsVsPeople\Reports\Report;
use Illuminate\Console\Command;

class ReportCommand extends Command
{
    protected $signature = 'bots-vs-people:report {--days=7 : How many days, ending today}';

    protected $description = 'Show how much of the site\'s traffic was people and how much was bots';

    public function handle(): int
    {
        $report = Report::make((int) $this->option('days'));

        if (! $report['has_data']) {
            $this->components->warn('Nothing recorded for this period yet.');

            return self::SUCCESS;
        }

        $t = $report['totals'];
        $this->newLine();
        $period = $report['days'] === 1 ? "Today ({$report['end']})" : "Last {$report['days']} days ({$report['start']} to {$report['end']})";
        $this->line("  <options=bold>{$period}</>, " . number_format($t['pages']) . ' page requests');
        $this->line("  People {$t['people_share']}%  ·  Suspected bots {$t['suspect_share']}%  ·  Bots {$t['bots_share']}%");
        $this->newLine();

        $this->table(
            ['Type', 'Page requests', 'All requests', 'Share'],
            array_map(fn ($row) => [$row['label'], number_format($row['pages']), number_format($row['requests']), $row['share'] . '%'], $report['categories'])
        );

        $this->table(
            ['Bot', 'Type', 'Operator', 'Page requests', 'Checked'],
            array_map(fn ($bot) => [
                $bot['name'],
                $bot['label'],
                $bot['operator'] ?? '',
                number_format($bot['p']),
                match ($bot['verification']) {
                    'verified' => 'Verified',
                    'mixed' => 'Partly verified',
                    'unverified' => 'Not verified',
                    'fake' => 'Fake',
                    default => '',
                },
            ], array_slice($report['bots'], 0, 15))
        );

        return self::SUCCESS;
    }
}
