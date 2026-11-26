<?php

namespace D3Creative\BotsVsPeople\Tests\Unit;

use D3Creative\BotsVsPeople\Ingest\LogImporter;
use D3Creative\BotsVsPeople\Reports\Report;
use D3Creative\BotsVsPeople\Tests\TestCase;
use D3Creative\BotsVsPeople\Verification\IpRanges;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

class VerificationTest extends TestCase
{
    private function fakeLists(): void
    {
        config(['bots-vs-people.verify.sources' => [
            'google' => ['https://ranges.test/googlebot.json'],
            'openai-gptbot' => ['https://ranges.test/gptbot.json'],
        ]]);

        Http::fake([
            'ranges.test/googlebot.json' => Http::response(['prefixes' => [['ipv4Prefix' => '192.0.2.0/24'], ['ipv6Prefix' => '2001:db8:1::/48']]]),
            'ranges.test/gptbot.json' => Http::response('', 503),
        ]);
    }

    public function test_it_downloads_ranges_and_keeps_going_when_one_list_fails(): void
    {
        $this->fakeLists();

        $result = IpRanges::refresh();

        $this->assertSame(['google'], $result['updated']);
        $this->assertArrayHasKey('openai-gptbot', $result['failed']);
        $this->assertTrue(IpRanges::check('192.0.2.44', 'google'));
        $this->assertTrue(IpRanges::check('2001:db8:1::5', 'google'));
        $this->assertFalse(IpRanges::check('198.51.100.1', 'google'));
        $this->assertNull(IpRanges::check('198.51.100.1', 'openai-gptbot'), 'no list means unknown, not fake');
        $this->assertFalse(IpRanges::isStale());
    }

    public function test_a_failed_download_keeps_the_previous_list(): void
    {
        $this->fakeLists();
        IpRanges::refresh();

        Http::fake(['*' => Http::response('', 500)]);
        IpRanges::refresh();

        $this->assertTrue(IpRanges::check('192.0.2.44', 'google'));
    }

    public function test_switching_verification_off_makes_no_requests_and_checks_nothing(): void
    {
        $this->fakeLists();
        IpRanges::refresh();
        config(['bots-vs-people.verify.enabled' => false]);

        $this->assertNull(IpRanges::check('192.0.2.44', 'google'));

        $this->artisan('bots-vs-people:ranges')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_real_and_fake_googlebots_are_told_apart(): void
    {
        $this->fakeLists();
        IpRanges::refresh();

        $log = '192.0.2.10 - - [20/Nov/2026:12:00:00 +0000] "GET / HTTP/1.1" 200 5 "-" "' . self::GOOGLEBOT . "\"\n"
            . '198.51.100.66 - - [20/Nov/2026:12:00:00 +0000] "GET /wp-admin HTTP/1.1" 404 5 "-" "' . self::GOOGLEBOT . "\"\n";
        $file = $this->storage . '/access.log';
        file_put_contents($file, $log);

        LogImporter::make()->importFile($file);
        $bots = collect(Report::make(1, CarbonImmutable::parse('2026-11-20'))['bots'])->keyBy('name');

        $this->assertSame('verified', $bots['Googlebot']['verification']);
        $this->assertSame('fake', $bots['Fake Googlebot']['verification']);
        $this->assertSame('impostor', $bots['Fake Googlebot']['category']);
    }

    public function test_the_published_format_parses(): void
    {
        $parsed = IpRanges::parse(json_decode('{"creationTime":"2026-11-26T15:45:48","prefixes":[{"ipv6Prefix":"2001:4860:4801:10::/64"},{"ipv4Prefix":"66.249.64.0/27"},{"ipv4Prefix":"not a range"}]}', true));

        $this->assertSame(['2001:4860:4801:10::/64', '66.249.64.0/27'], $parsed);
    }
}
