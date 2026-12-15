<?php

namespace D3Creative\Headcount\Classification;

use D3Creative\Headcount\Ingest\Hit;

/**
 * Decides what a request was. In order:
 *
 *  1. A bot in the catalogue, by user agent. One that claims a verifiable
 *     operator but came from outside its published IP ranges is a fake.
 *  2. A probe for files a Statamic site doesn't have (.env, wp-login.php):
 *     a vulnerability scanner, whatever it claims to be.
 *  3. A user agent that says it's a bot ("bot", "crawler", a URL) but isn't
 *     one we know by name.
 *  4. A browser user agent: a person if the visitor showed signs of a real
 *     browser that day and didn't ask for a file only crawlers read (a
 *     sitemap, robots.txt), otherwise a suspected bot.
 *  5. Anything else: an unrecognised client, counted with other bots.
 */
final class Classifier
{
    private const DECLARED_BOT = '#(bot|crawl|spider|slurp|scrap|fetcher|archiver|https?://|\+http|@[a-z0-9-]+\.[a-z]{2,})#i';

    private const NAMED_BOT = '#([a-z0-9][a-z0-9._-]*(?:bot|crawler|spider|fetcher|scraper|archiver)[a-z0-9._-]*)#i';

    private const BROWSER = '#^Mozilla/5\.0 \((Windows|Macintosh|iPhone|iPad|iPod|Linux|X11|Android|CrOS)[^)]*\).*(Chrome|Firefox|Safari|Edg|OPR|SamsungBrowser)/\d#';

    /** What requests for the config's probe paths are counted as. */
    public const PROBES = 'Admin probes';

    /**
     * Names this class used to give, mapped to what it gives now. Days are
     * stored under the name they were counted with, so Report reads an old
     * one as the new one rather than listing the same bot twice.
     */
    public const RENAMED = [
        'Probes for secrets and admin pages' => self::PROBES,
    ];

    /**
     * @param  list<string>  $probes  Regular expressions from the config
     * @param  list<string>  $crawlerFiles  Regular expressions from the config
     */
    public function __construct(
        private readonly array $probes = [],
        private readonly array $crawlerFiles = [],
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (array) config('headcount.probes', []),
            (array) config('headcount.crawler_files', []),
        );
    }

    /**
     * @param  bool  $visitorIsBrowser  The visitor showed signs of a real browser
     *                                  (headers or asset requests) at some point that day,
     *                                  and asked for no crawler file.
     * @return array{category: string, bot: ?string, verified: ?bool}
     */
    public function classify(Hit $hit, bool $visitorIsBrowser = false): array
    {
        $ua = trim($hit->userAgent);

        if ($ua === '' || $ua === '-') {
            return $this->isProbe($hit->path)
                ? $this->result(Category::SCANNER, self::PROBES)
                : $this->result(Category::LIBRARY, 'No user agent');
        }

        if ($entry = Catalogue::match($ua)) {
            if (isset($entry['verify']) && $hit->inRanges === false) {
                return $this->result(Category::IMPOSTOR, 'Fake ' . $entry['name'], false);
            }

            $verified = isset($entry['verify']) ? $hit->inRanges : null;

            return $this->result($entry['category'], $entry['name'], $verified);
        }

        if ($this->isProbe($hit->path)) {
            return $this->result(Category::SCANNER, self::PROBES);
        }

        $browserLike = self::looksLikeBrowser($ua);

        // A browser's first (...) names the device, and some phone brands
        // contain "bot" (CUBOT), so don't look for bot words there.
        $declared = $browserLike ? preg_replace('/\([^)]*\)/', '', $ua, 1) : $ua;

        if (preg_match(self::DECLARED_BOT, (string) $declared)) {
            return $this->result(Category::OTHER, $this->botName((string) $declared));
        }

        if ($browserLike) {
            return $visitorIsBrowser && ! $this->isCrawlerFile($hit->path)
                ? $this->result(Category::PEOPLE)
                : $this->result(Category::SUSPECT);
        }

        return $this->result(Category::OTHER, 'Unrecognised clients');
    }

    public static function looksLikeBrowser(string $userAgent): bool
    {
        return (bool) preg_match(self::BROWSER, $userAgent);
    }

    /**
     * Middleware only: whether a browser-looking request carried the headers
     * every current browser sends on a page load. HTTP libraries dressed up
     * with a Chrome user agent rarely send Accept-Language, and almost never
     * the Sec-Fetch-* headers Chrome (76+), Firefox (90+) and Safari (16.4+)
     * add to every navigation.
     *
     * Browsers only send Sec-Fetch-* to secure origins (HTTPS or localhost),
     * so on a plain-HTTP request their absence proves nothing, and an HTML
     * Accept header stands in for them. A site behind an HTTPS proxy that
     * Laravel doesn't trust looks insecure here, which only makes the check
     * more lenient, never stricter.
     */
    public static function hasBrowserHeaders(string $userAgent, ?string $acceptLanguage, ?string $secFetchMode, bool $secure = true, ?string $accept = null): bool
    {
        if (! self::looksLikeBrowser($userAgent) || trim((string) $acceptLanguage) === '') {
            return false;
        }

        if (trim((string) $secFetchMode) !== '') {
            return true;
        }

        if (! $secure) {
            return str_contains(strtolower((string) $accept), 'text/html') || ! self::isCurrentBrowser($userAgent);
        }

        // Older browsers that predate Sec-Fetch-* still count.
        return ! self::isCurrentBrowser($userAgent);
    }

    private static function isCurrentBrowser(string $userAgent): bool
    {
        if (preg_match('#(?:Chrome|CriOS)/(\d+)#', $userAgent, $m)) {
            return (int) $m[1] >= 80;
        }

        if (preg_match('#(?:Firefox|FxiOS)/(\d+)#', $userAgent, $m)) {
            return (int) $m[1] >= 90;
        }

        if (preg_match('#Version/(\d+)(?:\.(\d+))?.*Safari/#', $userAgent, $m)) {
            return (int) $m[1] > 16 || ((int) $m[1] === 16 && (int) ($m[2] ?? 0) >= 4);
        }

        return false;
    }

    public function isProbe(string $path): bool
    {
        return self::matchesAny($this->probes, $path);
    }

    /**
     * A file people don't open but crawlers do, like a sitemap or robots.txt.
     */
    public function isCrawlerFile(string $path): bool
    {
        return self::matchesAny($this->crawlerFiles, $path);
    }

    /**
     * @param  list<string>  $patterns
     */
    private static function matchesAny(array $patterns, string $path): bool
    {
        $lower = strtolower($path);

        foreach ($patterns as $pattern) {
            if (@preg_match($pattern, $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * "Mozilla/5.0 (compatible; FooBot/2.1; +https://foo.example)" → "FooBot".
     */
    private function botName(string $userAgent): string
    {
        if (preg_match(self::NAMED_BOT, $userAgent, $m)) {
            return mb_substr(rtrim($m[1], '._-'), 0, 60);
        }

        return 'Unnamed bots';
    }

    /**
     * @return array{category: string, bot: ?string, verified: ?bool}
     */
    private function result(string $category, ?string $bot = null, ?bool $verified = null): array
    {
        return ['category' => $category, 'bot' => $bot, 'verified' => $verified];
    }
}
