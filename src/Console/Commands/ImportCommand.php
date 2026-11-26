<?php

namespace D3Creative\BotsVsPeople\Console\Commands;

use D3Creative\BotsVsPeople\Ingest\LogImporter;
use Illuminate\Console\Command;

class ImportCommand extends Command
{
    protected $signature = 'bots-vs-people:import
        {files?* : Whole log files to import once, such as older rotated logs (.gz is fine). Leave out to read new lines from the logs in BOTS_VS_PEOPLE_LOG_PATHS}
        {--force : Import a file again even though it was imported before}';

    protected $description = 'Read web server access logs into Bots vs People';

    public function handle(): int
    {
        $importer = LogImporter::make();
        $files = (array) $this->argument('files');
        $failed = false;

        if ($files === []) {
            $paths = (array) config('bots-vs-people.log.paths', []);

            if ($paths === []) {
                $this->components->error('No logs are set. Add BOTS_VS_PEOPLE_LOG_PATHS to your .env, or pass a file to import once.');

                return self::FAILURE;
            }

            $results = $importer->importConfigured();
        } else {
            $results = [];

            foreach ($files as $file) {
                $results[$file] = $importer->importFile($file, (bool) $this->option('force'));
            }
        }

        foreach ($results as $file => $result) {
            if ($result['error']) {
                $failed = true;
                $this->components->error($result['error']);
            } elseif (! empty($result['skipped'])) {
                $this->components->warn("{$file} was imported before, so it was skipped. Use --force to import it again.");
            } else {
                $this->components->info("{$file}: read {$result['lines']} lines, counted {$result['counted']} requests.");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
