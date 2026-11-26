<?php

namespace D3Creative\BotsVsPeople\Ingest;

/**
 * Reads one line of the "combined" access log format, which NGINX (as
 * `combined`, and the `main` format most distributions define) and Apache
 * both write:
 *
 *   1.2.3.4 - - [26/Nov/2026:17:52:39 +0000] "GET /about HTTP/2.0" 200 1234 "referer" "user agent"
 *
 * Anything after the user agent (NGINX's `main` adds X-Forwarded-For) is
 * ignored.
 */
final class LogParser
{
    private const LINE = '/^(\S+) \S+ \S+ \[([^\]]+)\] "((?:[^"\\\\]|\\\\.)*)" (\d{3}) \S+ "(?:[^"\\\\]|\\\\.)*" "((?:[^"\\\\]|\\\\.)*)"/';

    /**
     * @return array{ip: string, time: int, method: string, target: string, status: int, user_agent: string}|null
     */
    public static function parse(string $line): ?array
    {
        if (! preg_match(self::LINE, $line, $m)) {
            return null;
        }

        $time = \DateTimeImmutable::createFromFormat('d/M/Y:H:i:s O', $m[2]);

        if ($time === false) {
            return null;
        }

        // "GET /path HTTP/1.1". A blank or junk request line (TLS hitting a
        // plain port, a scanner sending garbage) is still a request.
        $parts = explode(' ', self::unescape($m[3]));
        $method = count($parts) >= 2 ? strtoupper(substr($parts[0], 0, 10)) : '-';
        $target = count($parts) >= 2 ? $parts[1] : '/';

        return [
            'ip' => $m[1],
            'time' => $time->getTimestamp(),
            'method' => $method,
            'target' => $target,
            'status' => (int) $m[4],
            'user_agent' => self::unescape($m[5]),
        ];
    }

    /**
     * NGINX writes " and \ as \x22 and \x5C, Apache as \" and \\.
     */
    private static function unescape(string $value): string
    {
        $value = preg_replace_callback('/\\\\x([0-9a-fA-F]{2})/', fn ($m) => chr(hexdec($m[1])), $value) ?? $value;

        return str_replace(['\\"', '\\\\'], ['"', '\\'], $value);
    }
}
