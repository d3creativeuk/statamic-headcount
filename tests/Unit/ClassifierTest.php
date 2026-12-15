<?php

namespace D3Creative\Headcount\Tests\Unit;

use D3Creative\Headcount\Classification\Catalogue;
use D3Creative\Headcount\Classification\Category;
use D3Creative\Headcount\Classification\Classifier;
use D3Creative\Headcount\Reports\Report;
use D3Creative\Headcount\Storage\DayStore;
use D3Creative\Headcount\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ClassifierTest extends TestCase
{
    public static function knownBots(): array
    {
        return [
            'Googlebot' => [self::GOOGLEBOT, Category::SEARCH, 'Googlebot'],
            'Googlebot smartphone' => ['Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', Category::SEARCH, 'Googlebot'],
            'Bingbot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm) Chrome/116.0.1938.76 Safari/537.36', Category::SEARCH, 'Bingbot'],
            'GPTBot' => [self::GPTBOT, Category::AI, 'GPTBot'],
            'ChatGPT-User' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot', Category::AI, 'ChatGPT-User'],
            'ClaudeBot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)', Category::AI, 'ClaudeBot'],
            'Meta AI crawler (seen on d3creative.uk)' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 (compatible; meta-externalagent/1.1 (+https://developers.facebook.com/docs/sharing/webmasters/crawler))', Category::AI, 'Meta AI crawler'],
            'AhrefsBot' => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)', Category::SEO, 'AhrefsBot'],
            'LinkedIn preview' => ['LinkedInBot/1.0 (compatible; Mozilla/5.0; Apache-HttpClient +http://www.linkedin.com)', Category::SOCIAL, 'LinkedIn'],
            'UptimeRobot (seen on d3creative.uk)' => ['Mozilla/5.0+(compatible; UptimeRobot/2.0; http://www.uptimerobot.com/)', Category::MONITOR, 'UptimeRobot'],
            'Lighthouse (seen on d3creative.uk)' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36 Chrome-Lighthouse', Category::TOOL, 'Lighthouse'],
            'curl' => ['curl/8.7.1', Category::LIBRARY, 'curl'],
            'Censys' => ['Mozilla/5.0 (compatible; CensysInspect/1.1; +https://about.censys.io/)', Category::SCANNER, 'Censys'],
        ];
    }

    #[DataProvider('knownBots')]
    public function test_known_bots_are_named(string $userAgent, string $category, string $name): void
    {
        $result = $this->classifier()->classify($this->hit(userAgent: $userAgent));

        $this->assertSame($category, $result['category']);
        $this->assertSame($name, $result['bot']);
    }

    public function test_a_browser_that_showed_browser_signs_is_a_person(): void
    {
        $result = $this->classifier()->classify($this->hit(userAgent: self::IPHONE), visitorIsBrowser: true);

        $this->assertSame(Category::PEOPLE, $result['category']);
        $this->assertNull($result['bot']);
    }

    public function test_a_browser_without_browser_signs_is_a_suspected_bot(): void
    {
        $result = $this->classifier()->classify($this->hit(userAgent: self::CHROME), visitorIsBrowser: false);

        $this->assertSame(Category::SUSPECT, $result['category']);
    }

    public function test_a_probe_is_a_scanner_whatever_it_claims_to_be(): void
    {
        foreach (['/.env', '/wp-login.php', '/.git/config', '/xmlrpc.php', '/vendor/phpunit/phpunit/src/Util/PHP/eval-stdin.php', '/backup.sql', '/shell.php'] as $path) {
            $result = $this->classifier()->classify($this->hit(path: $path, userAgent: self::CHROME), visitorIsBrowser: true);

            $this->assertSame(Category::SCANNER, $result['category'], $path);
        }
    }

    public function test_ordinary_paths_are_not_probes(): void
    {
        foreach (['/', '/index.php', '/services/statamic-maintenance', '/blog/how-to-use-.env-files', '/img/asset/photo.jpg'] as $path) {
            $this->assertFalse($this->classifier()->isProbe($path), $path);
        }
    }

    public function test_a_crawler_file_is_never_a_person(): void
    {
        foreach (['/sitemap.xml', '/sitemap_index.xml', '/fr/sitemap.xml', '/post-sitemap.xml', '/sitemap.xml.gz', '/robots.txt', '/llms.txt', '/llms-full.txt', '/ads.txt', '/Sitemap.XML'] as $path) {
            $this->assertTrue($this->classifier()->isCrawlerFile($path), $path);

            $result = $this->classifier()->classify($this->hit(path: $path, userAgent: self::CHROME), visitorIsBrowser: true);
            $this->assertSame(Category::SUSPECT, $result['category'], $path);
        }
    }

    public function test_ordinary_paths_are_not_crawler_files(): void
    {
        foreach (['/', '/sitemap', '/glossary/sitemap', '/blog/what-is-a-sitemap', '/blog/robots.txt-explained', '/feed.xml', '/assets/sitemap-guide.pdf'] as $path) {
            $this->assertFalse($this->classifier()->isCrawlerFile($path), $path);
        }
    }

    public function test_every_configured_crawler_file_compiles(): void
    {
        foreach (config('headcount.crawler_files') as $pattern) {
            $this->assertNotFalse(@preg_match($pattern, '/'), $pattern);
        }
    }

    public function test_a_claimed_bot_outside_its_ranges_is_fake(): void
    {
        $result = $this->classifier()->classify($this->hit(userAgent: self::GOOGLEBOT, inRanges: false));

        $this->assertSame(Category::IMPOSTOR, $result['category']);
        $this->assertSame('Fake Googlebot', $result['bot']);
    }

    public function test_a_claimed_bot_inside_its_ranges_is_verified(): void
    {
        $result = $this->classifier()->classify($this->hit(userAgent: self::GOOGLEBOT, inRanges: true));

        $this->assertSame(Category::SEARCH, $result['category']);
        $this->assertTrue($result['verified']);
    }

    public function test_an_unknown_declared_bot_is_named_from_its_user_agent(): void
    {
        $result = $this->classifier()->classify($this->hit(userAgent: 'Mozilla/5.0 (compatible; WidgetCrawlerBot/3.1; +https://widgets.example/bot)'));

        $this->assertSame(Category::OTHER, $result['category']);
        $this->assertSame('WidgetCrawlerBot', $result['bot']);
    }

    public function test_a_phone_brand_containing_bot_is_still_a_browser(): void
    {
        $cubot = 'Mozilla/5.0 (Linux; Android 10; CUBOT X30) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36';

        $result = $this->classifier()->classify($this->hit(userAgent: $cubot), visitorIsBrowser: true);

        $this->assertSame(Category::PEOPLE, $result['category']);
    }

    public function test_in_app_browsers_are_people_not_link_previews(): void
    {
        foreach ([
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/22B83 [Pinterest/iOS]',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/22B83 Barcelona 361.0.0.29.88',
        ] as $userAgent) {
            $this->assertNull(Catalogue::match($userAgent), $userAgent);
        }
    }

    public function test_no_user_agent_is_a_script(): void
    {
        $result = $this->classifier()->classify($this->hit(userAgent: ''));

        $this->assertSame(Category::LIBRARY, $result['category']);
        $this->assertSame('No user agent', $result['bot']);
    }

    public function test_browser_headers(): void
    {
        $this->assertTrue(Classifier::hasBrowserHeaders(self::CHROME, 'en-GB,en;q=0.9', 'navigate'));
        $this->assertFalse(Classifier::hasBrowserHeaders(self::CHROME, 'en-GB', null), 'current Chrome always sends Sec-Fetch-Mode');
        $this->assertFalse(Classifier::hasBrowserHeaders(self::CHROME, null, 'navigate'), 'no Accept-Language');
        $this->assertTrue(Classifier::hasBrowserHeaders('Mozilla/5.0 (Windows NT 6.1) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/70.0.3538.110 Safari/537.36', 'en-GB', null), 'Chrome 70 predates Sec-Fetch');
        $this->assertFalse(Classifier::hasBrowserHeaders('curl/8.7.1', 'en', 'navigate'));
    }

    /**
     * Browsers only send Sec-Fetch-* to secure origins. Chromium loading a
     * plain-HTTP page sends Accept-Language and an HTML Accept, nothing else.
     */
    public function test_plain_http_doesnt_need_sec_fetch_headers(): void
    {
        $accept = 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8';

        $this->assertTrue(Classifier::hasBrowserHeaders(self::CHROME, 'en-GB,en;q=0.9', null, secure: false, accept: $accept));
        $this->assertFalse(Classifier::hasBrowserHeaders(self::CHROME, 'en-GB,en;q=0.9', null, secure: false, accept: '*/*'), 'a script with a browser UA');
        $this->assertFalse(Classifier::hasBrowserHeaders(self::CHROME, 'en-GB,en;q=0.9', null, secure: true, accept: $accept), 'over HTTPS Chrome always sends them');
    }

    public function test_every_catalogue_entry_is_well_formed(): void
    {
        $sources = array_keys(config('headcount.verify.sources'));
        $names = [];

        foreach (Catalogue::entries() as $entry) {
            $this->assertNotEmpty($entry['match'], $entry['name']);
            $this->assertArrayHasKey($entry['category'], Category::ALL, $entry['name']);
            $this->assertNotContains($entry['name'], $names, 'Duplicate name');

            if (isset($entry['verify'])) {
                $this->assertContains($entry['verify'], $sources, $entry['name']);
            }

            $names[] = $entry['name'];
        }
    }

    public function test_every_configured_probe_compiles(): void
    {
        foreach (config('headcount.probes') as $pattern) {
            $this->assertNotFalse(@preg_match($pattern, '/'), $pattern);
        }
    }

    public function test_days_stored_under_a_bots_old_name_count_under_its_new_one(): void
    {
        $this->travelTo('2026-11-21 12:00:00');
        $old = array_key_first(Classifier::RENAMED);
        $bot = fn ($pages) => ['c' => Category::SCANNER, 'r' => $pages, 'p' => $pages, 'ok' => 0, 'un' => 0];

        // Counted before the rename, then after, including a day with both.
        DayStore::update('2026-11-19', fn ($day) => ['b' => [$old => $bot(2)], 'bp' => [$old => ['/.env' => 2]]] + $day);
        DayStore::update('2026-11-20', fn ($day) => ['b' => [$old => $bot(1), Classifier::PROBES => $bot(3)]] + $day);
        DayStore::update('2026-11-21', fn ($day) => ['b' => [Classifier::PROBES => $bot(4)], 'bp' => [Classifier::PROBES => ['/.env' => 1]]] + $day);

        $report = Report::make(7);

        $this->assertSame([Classifier::PROBES], array_column($report['bot_list'], 'name'));
        $this->assertSame(10, $report['bots'][0]['p']);
        $this->assertSame([['path' => '/.env', 'count' => 3]], $report['bots'][0]['top_paths']);
        $this->assertSame([2, 4, 4], array_map(fn ($point) => $point['b'][Classifier::PROBES] ?? 0, array_slice($report['series'], -3)));
    }
}
