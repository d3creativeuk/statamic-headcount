<?php

namespace D3Creative\Headcount\Tests\Unit;

use D3Creative\Headcount\Http\Middleware\RecordRequest;
use D3Creative\Headcount\Ingest\Buffer;
use D3Creative\Headcount\Storage\Aggregator;
use D3Creative\Headcount\Storage\DayStore;
use D3Creative\Headcount\Tests\TestCase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MiddlewareTest extends TestCase
{
    /**
     * terminate() skips console runs (static site generators render pages
     * through the kernel), and the test suite is one, so call record().
     */
    private function record(string $uri, string $userAgent, array $headers = [], int $status = 200, string $ip = '203.0.113.5'): void
    {
        $server = ['HTTP_USER_AGENT' => $userAgent, 'REMOTE_ADDR' => $ip];

        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $middleware = new class extends RecordRequest
        {
            public function recordNow(Request $request, Response $response): void
            {
                $this->record($request, $response);
            }
        };

        $middleware->recordNow(Request::create($uri, 'GET', server: $server), new Response('', $status));
    }

    public function test_it_is_in_the_web_group(): void
    {
        $this->assertContains(RecordRequest::class, $this->app['router']->getMiddlewareGroups()['web']);
    }

    public function test_it_buffers_requests_and_the_aggregator_counts_them(): void
    {
        $this->travelTo('2026-11-20 12:00:00');

        $this->record('/about?email=someone@example.com', self::CHROME, ['Accept-Language' => 'en-GB', 'Sec-Fetch-Mode' => 'navigate']);
        // A different visitor sending the same user agent without browser headers.
        $this->record('/pricing', self::CHROME, ip: '203.0.113.99');
        $this->record('/blog', self::GPTBOT);

        $buffered = file_get_contents(Buffer::file());
        $this->assertStringNotContainsString('someone@example.com', $buffered, 'query strings are dropped');
        $this->assertStringNotContainsString('203.0.113.5', $buffered, 'no IP addresses');

        $this->assertSame(3, Aggregator::make()->flushBuffer());
        $this->assertSame(0, Buffer::size());

        $day = DayStore::read('2026-11-20');
        $this->assertSame(['/about' => 1], $day['pp']['people']);
        $this->assertSame(['/pricing' => 1], $day['pp']['suspect']);
        $this->assertSame(1, $day['b']['GPTBot']['p']);
    }

    public function test_a_real_browser_counts_as_a_person_over_http_and_https(): void
    {
        $this->travelTo('2026-11-20 12:00:00');
        $accept = 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8';

        // Headers Chromium actually sent to a plain-HTTP and an HTTPS origin.
        $this->record('http://example.test/plain', self::CHROME, ['Accept' => $accept, 'Accept-Language' => 'en-GB,en;q=0.9'], ip: '203.0.113.20');
        $this->record('https://example.test/secure', self::CHROME, ['Accept' => $accept, 'Accept-Language' => 'en-GB,en;q=0.9', 'Sec-Fetch-Mode' => 'navigate'], ip: '203.0.113.21');
        // A script over HTTPS with a browser UA and a language, but no Sec-Fetch.
        $this->record('https://example.test/scripted', self::CHROME, ['Accept' => $accept, 'Accept-Language' => 'en'], ip: '203.0.113.22');

        Aggregator::make()->flushBuffer();
        $day = DayStore::read('2026-11-20');

        $this->assertSame(['/plain' => 1, '/secure' => 1], $day['pp']['people']);
        $this->assertSame(['/scripted' => 1], $day['pp']['suspect']);
    }

    public function test_a_browser_that_reads_the_sitemap_is_a_crawler_for_the_day(): void
    {
        $this->travelTo('2026-11-20 12:00:00');
        $headers = ['Accept-Language' => 'en-GB', 'Sec-Fetch-Mode' => 'navigate'];

        // A person, and a crawler sending every header a browser does.
        $this->record('/about', self::CHROME, $headers, ip: '203.0.113.30');
        $this->record('/sitemap.xml', self::CHROME, $headers, ip: '203.0.113.31');
        $this->record('/pricing', self::CHROME, $headers, ip: '203.0.113.31');
        Aggregator::make()->flushBuffer();

        $day = DayStore::read('2026-11-20');
        $this->assertSame(['/about' => 1], $day['pp']['people']);
        $this->assertSame(['/sitemap.xml' => 1, '/pricing' => 1], $day['pp']['suspect']);
        $this->assertSame(['people' => 1, 'suspect' => 1], $day['vis']);

        // Later that day it still isn't a person.
        $this->record('/contact', self::CHROME, $headers, ip: '203.0.113.31');
        Aggregator::make()->flushBuffer();

        $day = DayStore::read('2026-11-20');
        $this->assertSame(['/about' => 1], $day['pp']['people']);
        $this->assertSame(1, $day['pp']['suspect']['/contact']);
        $this->assertSame(['people' => 1, 'suspect' => 1], $day['vis']);
    }

    public function test_a_person_who_then_reads_the_sitemap_moves_to_suspected_bots(): void
    {
        $this->travelTo('2026-11-20 12:00:00');
        $headers = ['Accept-Language' => 'en-GB', 'Sec-Fetch-Mode' => 'navigate'];

        $this->record('/about', self::CHROME, $headers);
        Aggregator::make()->flushBuffer();
        $this->assertSame(['people' => 1, 'suspect' => 0], DayStore::read('2026-11-20')['vis']);

        $this->record('/sitemap.xml', self::CHROME, $headers);
        $this->record('/blog', self::CHROME, $headers);
        Aggregator::make()->flushBuffer();

        $day = DayStore::read('2026-11-20');
        $this->assertSame(['people' => 0, 'suspect' => 1], $day['vis']);
        $this->assertSame(['/about' => 1], $day['pp']['people'], 'what was already counted stays');
        $this->assertSame(['/sitemap.xml' => 1, '/blog' => 1], $day['pp']['suspect']);
    }

    public function test_the_control_panel_isnt_recorded(): void
    {
        $this->record('/cp/utilities/headcount', self::CHROME);

        $this->assertSame(0, Buffer::size());
    }

    public function test_a_full_buffer_stops_recording_and_says_so(): void
    {
        config(['headcount.limits.buffer_megabytes' => 1]);
        @mkdir(dirname(Buffer::file()), 0775, true);
        file_put_contents(Buffer::file(), str_repeat('x', 1024 * 1024));

        $this->record('/', self::CHROME);

        $this->assertSame(1024 * 1024, Buffer::size());
        $this->assertFileExists(Buffer::fullMarker());
    }

    public function test_terminate_never_throws(): void
    {
        config(['headcount.limits.buffer_megabytes' => 'not a number']);

        (new RecordRequest)->terminate(Request::create('/'), new Response);

        $this->addToAssertionCount(1);
    }

    public function test_a_failed_count_puts_the_lines_back(): void
    {
        $this->record('/', self::GPTBOT);
        $before = file_get_contents(Buffer::file());

        // A days folder that's a file makes every write fail.
        @mkdir($this->storage . '/app/headcount', 0775, true);
        file_put_contents(DayStore::directory(), 'not a folder');

        try {
            Aggregator::make()->flushBuffer();
            $this->fail('Expected the count to fail');
        } catch (\Throwable $e) {
            $this->assertSame($before, file_get_contents(Buffer::file()));
        }
    }
}
