<?php

namespace D3Creative\Headcount\Tests\Unit;

use D3Creative\Headcount\Ingest\LogImporter;
use D3Creative\Headcount\Ingest\LogParser;
use D3Creative\Headcount\Reports\Report;
use D3Creative\Headcount\Storage\DayStore;
use D3Creative\Headcount\Support\State;
use D3Creative\Headcount\Tests\TestCase;
use Carbon\CarbonImmutable;

class LogImportTest extends TestCase
{
    private function line(string $ip, string $request, int $status, string $userAgent, string $time = '20/Nov/2026:12:00:00 +0000', string $extra = ' "-"'): string
    {
        return "{$ip} - - [{$time}] \"{$request}\" {$status} 1234 \"-\" \"{$userAgent}\"{$extra}\n";
    }

    private function logFile(string $contents): string
    {
        $file = $this->storage . '/access.log';
        file_put_contents($file, $contents);

        return $file;
    }

    public function test_it_parses_nginx_main_format_with_forwarded_for(): void
    {
        $row = LogParser::parse(rtrim($this->line('198.51.100.7', 'GET /services/statamic-maintenance?utm_source=x HTTP/2.0', 200, self::CHROME)));

        $this->assertSame('198.51.100.7', $row['ip']);
        $this->assertSame('GET', $row['method']);
        $this->assertSame('/services/statamic-maintenance?utm_source=x', $row['target']);
        $this->assertSame(200, $row['status']);
        $this->assertSame(self::CHROME, $row['user_agent']);
        $this->assertSame(strtotime('2026-11-20 12:00:00 UTC'), $row['time']);
    }

    public function test_it_parses_apache_combined_and_escaped_quotes(): void
    {
        $row = LogParser::parse('198.51.100.7 - frank [20/Nov/2026:12:00:00 +0100] "GET / HTTP/1.1" 404 - "https://ref.example/" "Bot \"quoted\" agent"');

        $this->assertSame('Bot "quoted" agent', $row['user_agent']);
        $this->assertSame(strtotime('2026-11-20 11:00:00 UTC'), $row['time']);

        $nginx = LogParser::parse('198.51.100.7 - - [20/Nov/2026:12:00:00 +0000] "GET / HTTP/1.1" 200 5 "-" "Bot \x22quoted\x22 agent"');
        $this->assertSame('Bot "quoted" agent', $nginx['user_agent']);
    }

    public function test_a_junk_request_line_still_counts(): void
    {
        $row = LogParser::parse('198.51.100.7 - - [20/Nov/2026:12:00:00 +0000] "\x16\x03\x01" 400 157 "-" "-"');

        $this->assertSame('-', $row['method']);
        $this->assertSame('/', $row['target']);
        $this->assertSame(400, $row['status']);
    }

    public function test_lines_that_arent_access_log_lines_are_skipped(): void
    {
        $this->assertNull(LogParser::parse('2026/11/20 12:00:00 [error] 123#123: something broke'));
        $this->assertNull(LogParser::parse(''));
    }

    public function test_a_page_with_its_assets_is_a_person_and_a_page_alone_is_suspected(): void
    {
        $log = $this->line('198.51.100.1', 'GET / HTTP/2.0', 200, self::IPHONE)
            . $this->line('198.51.100.1', 'GET /build/assets/site-abc123.css HTTP/2.0', 200, self::IPHONE)
            . $this->line('198.51.100.1', 'GET /build/assets/site-abc123.js HTTP/2.0', 200, self::IPHONE)
            . $this->line('198.51.100.2', 'GET /pricing HTTP/1.1', 200, self::CHROME)
            . $this->line('198.51.100.3', 'GET /.env HTTP/1.1', 404, self::CHROME)
            . $this->line('198.51.100.4', 'GET /blog HTTP/1.1', 200, self::GPTBOT);

        $result = LogImporter::make()->importFile($this->logFile($log));

        $this->assertSame(6, $result['lines']);

        $day = DayStore::read('2026-11-20');

        $this->assertSame(['r' => 3, 'p' => 1], $day['c']['people']);
        $this->assertSame(['r' => 1, 'p' => 1], $day['c']['suspect']);
        $this->assertSame(1, $day['c']['scanner']['p']);
        $this->assertSame(1, $day['c']['ai']['p']);
        $this->assertSame(['people' => 1, 'suspect' => 1], $day['vis']);
        $this->assertSame(['/blog' => 1], $day['bp']['GPTBot']);
    }

    public function test_a_headless_browser_that_reads_robots_txt_isnt_a_person(): void
    {
        $log = $this->line('198.51.100.9', 'GET /robots.txt HTTP/1.1', 200, self::CHROME)
            . $this->line('198.51.100.9', 'GET /sitemap.xml HTTP/1.1', 200, self::CHROME)
            . $this->line('198.51.100.9', 'GET /pricing HTTP/1.1', 200, self::CHROME)
            . $this->line('198.51.100.9', 'GET /build/assets/site-abc123.css HTTP/1.1', 200, self::CHROME);

        LogImporter::make()->importFile($this->logFile($log));

        $day = DayStore::read('2026-11-20');
        $this->assertArrayNotHasKey('people', $day['c'] ?? []);
        $this->assertSame(['r' => 4, 'p' => 3], $day['c']['suspect']);
        $this->assertSame(['people' => 0, 'suspect' => 1], $day['vis']);
    }

    public function test_incremental_reads_pick_up_where_they_stopped(): void
    {
        $file = $this->logFile($this->line('198.51.100.4', 'GET /a HTTP/1.1', 200, self::GPTBOT));
        config(['headcount.log.paths' => [$file]]);

        LogImporter::make()->importConfigured();
        file_put_contents($file, $this->line('198.51.100.4', 'GET /b HTTP/1.1', 200, self::GPTBOT), FILE_APPEND);
        LogImporter::make()->importConfigured();
        LogImporter::make()->importConfigured();

        $this->assertSame(['/a' => 1, '/b' => 1], DayStore::read('2026-11-20')['bp']['GPTBot']);
    }

    public function test_a_line_still_being_written_waits_for_the_next_run(): void
    {
        $file = $this->logFile($this->line('198.51.100.4', 'GET /a HTTP/1.1', 200, self::GPTBOT) . '198.51.100.4 - - [20/Nov/2026:12:00:00 +0000] "GET /b');
        config(['headcount.log.paths' => [$file]]);

        LogImporter::make()->importConfigured();
        $this->assertSame(['/a' => 1], DayStore::read('2026-11-20')['bp']['GPTBot']);

        file_put_contents($file, ' HTTP/1.1" 200 5 "-" "' . self::GPTBOT . "\"\n", FILE_APPEND);
        LogImporter::make()->importConfigured();

        $this->assertSame(['/a' => 1, '/b' => 1], DayStore::read('2026-11-20')['bp']['GPTBot']);
    }

    public function test_after_rotation_it_finishes_the_old_file_then_reads_the_new_one(): void
    {
        $file = $this->logFile($this->line('198.51.100.4', 'GET /a HTTP/1.1', 200, self::GPTBOT));
        config(['headcount.log.paths' => [$file]]);

        LogImporter::make()->importConfigured();

        // More lines land, then logrotate moves the file aside (delaycompress
        // keeps .1 uncompressed) and NGINX opens a new one.
        file_put_contents($file, $this->line('198.51.100.4', 'GET /b HTTP/1.1', 200, self::GPTBOT), FILE_APPEND);
        rename($file, $file . '.1');
        file_put_contents($file, $this->line('198.51.100.4', 'GET /c HTTP/1.1', 200, self::GPTBOT));

        LogImporter::make()->importConfigured();

        $this->assertSame(['/a' => 1, '/b' => 1, '/c' => 1], DayStore::read('2026-11-20')['bp']['GPTBot']);
    }

    public function test_an_unreadable_log_is_reported_not_thrown(): void
    {
        config(['headcount.log.paths' => ['/nonexistent/access.log']]);

        $results = LogImporter::make()->importConfigured();

        $this->assertStringContainsString("doesn't exist", $results['/nonexistent/access.log']['error']);
        $this->assertStringContainsString("doesn't exist", State::all()['logs']['/nonexistent/access.log']['error']);
    }

    public function test_a_whole_file_import_isnt_counted_twice(): void
    {
        $file = $this->logFile($this->line('198.51.100.4', 'GET /a HTTP/1.1', 200, self::GPTBOT));

        LogImporter::make()->importFile($file);
        $again = LogImporter::make()->importFile($file);

        $this->assertTrue($again['skipped']);
        $this->assertSame(1, DayStore::read('2026-11-20')['c']['ai']['r']);
    }

    public function test_gzipped_logs_import(): void
    {
        $file = $this->storage . '/access.log.2.gz';
        file_put_contents($file, gzencode($this->line('198.51.100.4', 'GET /a HTTP/1.1', 200, self::GPTBOT)));

        $result = LogImporter::make()->importFile($file);

        $this->assertSame(1, $result['counted']);
    }

    public function test_the_control_panel_and_excluded_ips_are_left_out(): void
    {
        config(['headcount.exclude.ips' => ['198.51.100.0/24']]);

        $log = $this->line('203.0.113.9', 'GET /cp/dashboard HTTP/1.1', 200, self::CHROME)
            . $this->line('198.51.100.9', 'GET / HTTP/1.1', 200, self::CHROME)
            . $this->line('203.0.113.9', 'GET /about HTTP/1.1', 200, self::GPTBOT);

        LogImporter::make()->importFile($this->logFile($log));

        $day = DayStore::read('2026-11-20');
        $this->assertSame(['ai'], array_keys($day['c']));
    }

    public function test_no_ip_address_is_stored(): void
    {
        LogImporter::make()->importFile($this->logFile($this->line('198.51.100.77', 'GET / HTTP/1.1', 200, self::CHROME)));

        foreach (glob($this->storage . '/app/headcount/{,days/}*.json', GLOB_BRACE) as $file) {
            $this->assertStringNotContainsString('198.51.100.77', file_get_contents($file), basename($file));
        }
    }

    public function test_the_report_adds_up_the_days(): void
    {
        $log = $this->line('198.51.100.1', 'GET / HTTP/2.0', 200, self::IPHONE)
            . $this->line('198.51.100.1', 'GET /site.css HTTP/2.0', 200, self::IPHONE)
            . $this->line('198.51.100.4', 'GET /blog HTTP/1.1', 200, self::GPTBOT, '21/Nov/2026:09:00:00 +0000')
            . $this->line('198.51.100.5', 'GET /blog HTTP/1.1', 200, self::GPTBOT, '21/Nov/2026:09:00:00 +0000');

        LogImporter::make()->importFile($this->logFile($log));

        $report = Report::make(7, CarbonImmutable::parse('2026-11-21'));

        $this->assertTrue($report['has_data']);
        $this->assertSame(3, $report['totals']['pages']);
        $this->assertSame(1, $report['totals']['people']);
        $this->assertSame(33.3, $report['totals']['people_share']);
        $this->assertSame(66.7, $report['totals']['bots_share']);
        $this->assertSame('GPTBot', $report['bots'][0]['name']);
        $this->assertSame('OpenAI', $report['bots'][0]['operator']);
        $this->assertSame([['path' => '/blog', 'count' => 2]], $report['ai_paths']);
        $this->assertSame([['path' => '/', 'count' => 1]], $report['people_paths']);
        $this->assertCount(7, $report['series']);
    }
}
