<?php

namespace D3Creative\BotsVsPeople\Verification;

use D3Creative\BotsVsPeople\Support\Storage;
use D3Creative\BotsVsPeople\Support\Visitor;
use Illuminate\Support\Facades\Http;

/**
 * The IP ranges search and AI operators publish for their bots, used to tell
 * a real Googlebot from anyone sending its user agent.
 *
 * Downloaded by refresh() from the console only (the scheduler, weekly).
 * Web requests only ever read the stored copy, so a slow or failing download
 * can never hold up a page. Every source uses the same format:
 * {"prefixes": [{"ipv4Prefix": "66.249.64.0/27"}, {"ipv6Prefix": "..."}]}
 */
final class IpRanges
{
    /** @var array<string, mixed>|null */
    private static ?array $loaded = null;

    private static ?int $loadedMtime = null;

    public static function file(): string
    {
        return Storage::base('ranges.json');
    }

    public static function enabled(): bool
    {
        return filter_var(config('bots-vs-people.verify.enabled', true), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * True inside the operator's ranges, false outside, null when the ranges
     * aren't available (verification off, never downloaded, unknown key).
     */
    public static function check(string $ip, ?string $key): ?bool
    {
        if ($key === null || ! self::enabled()) {
            return null;
        }

        $ranges = self::data()['sets'][$key] ?? null;

        if (! is_array($ranges) || $ranges === []) {
            return null;
        }

        return Visitor::ipIn($ip, $ranges);
    }

    public static function isStale(): bool
    {
        $fetched = (int) (self::data()['fetched_at'] ?? 0);
        $days = max(1, (int) config('bots-vs-people.verify.refresh_days', 7));

        return $fetched < time() - $days * 86400;
    }

    /**
     * Download every configured list. A list that fails keeps its previous
     * copy, so one operator's outage doesn't stop the others verifying.
     *
     * @return array{updated: list<string>, failed: array<string, string>}
     */
    public static function refresh(): array
    {
        $previous = self::data();
        $sets = $previous['sets'] ?? [];
        $updated = [];
        $failed = [];

        foreach ((array) config('bots-vs-people.verify.sources', []) as $key => $urls) {
            $prefixes = [];
            $error = null;

            foreach ((array) $urls as $url) {
                try {
                    $response = Http::timeout(15)->acceptJson()->get($url);

                    if (! $response->successful()) {
                        throw new \RuntimeException("HTTP {$response->status()} from {$url}");
                    }

                    $parsed = self::parse((array) $response->json());

                    if ($parsed === []) {
                        throw new \RuntimeException("No prefixes in {$url}");
                    }

                    array_push($prefixes, ...$parsed);
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                    break;
                }
            }

            if ($error === null) {
                $sets[$key] = array_values(array_unique($prefixes));
                $updated[] = (string) $key;
            } else {
                $failed[(string) $key] = mb_substr($error, 0, 300);
            }
        }

        // Drop sets whose source was removed from the config.
        $sets = array_intersect_key($sets, (array) config('bots-vs-people.verify.sources', []));

        Storage::writeJson(self::file(), [
            'fetched_at' => time(),
            'sets' => $sets,
            'errors' => $failed,
        ]);

        self::$loaded = null;

        return ['updated' => $updated, 'failed' => $failed];
    }

    /**
     * @param  array<string, mixed>  $json
     * @return list<string>
     */
    public static function parse(array $json): array
    {
        $out = [];

        foreach ((array) ($json['prefixes'] ?? []) as $prefix) {
            $cidr = $prefix['ipv4Prefix'] ?? $prefix['ipv6Prefix'] ?? null;

            if (is_string($cidr) && preg_match('#^[0-9a-f:.]+/\d{1,3}$#i', $cidr)) {
                $out[] = $cidr;
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public static function data(): array
    {
        $file = self::file();
        $mtime = is_file($file) ? (int) @filemtime($file) : null;

        if (self::$loaded === null || self::$loadedMtime !== $mtime) {
            self::$loaded = Storage::readJson($file);
            self::$loadedMtime = $mtime;
        }

        return self::$loaded;
    }

    public static function forget(): void
    {
        self::$loaded = null;
        self::$loadedMtime = null;
    }
}
