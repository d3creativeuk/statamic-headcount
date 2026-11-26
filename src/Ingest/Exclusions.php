<?php

namespace D3Creative\BotsVsPeople\Ingest;

use D3Creative\BotsVsPeople\Support\Visitor;

/**
 * Requests to leave out: the Control Panel, and anything configured under
 * bots-vs-people.exclude.
 */
final class Exclusions
{
    public static function skip(string $path, string $userAgent, string $ip): bool
    {
        $cp = '/' . trim((string) config('statamic.cp.route', 'cp'), '/');

        if ($cp !== '/' && ($path === $cp || str_starts_with($path, $cp . '/'))) {
            return true;
        }

        foreach ((array) config('bots-vs-people.exclude.paths', []) as $pattern) {
            if (is_string($pattern) && $pattern !== '' && Paths::matches($path, $pattern)) {
                return true;
            }
        }

        foreach ((array) config('bots-vs-people.exclude.user_agents', []) as $needle) {
            if (is_string($needle) && $needle !== '' && stripos($userAgent, $needle) !== false) {
                return true;
            }
        }

        $ips = array_values(array_filter((array) config('bots-vs-people.exclude.ips', []), 'is_string'));

        return $ips !== [] && Visitor::ipIn($ip, $ips);
    }
}
