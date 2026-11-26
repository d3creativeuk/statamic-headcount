<?php

namespace D3Creative\BotsVsPeople\Ingest;

/**
 * Path helpers shared by both sources.
 */
final class Paths
{
    private const ASSET = '/\.(css|js|mjs|map|woff2?|ttf|otf|eot|png|jpe?g|gif|webp|avif|svg|ico|mp4|webm|mp3|pdf)$/i';

    private const EVIDENCE = '/\.(css|js|mjs|woff2?|ttf|otf|png|jpe?g|gif|webp|avif|svg)$/i';

    /**
     * Without the query string (which can hold emails or tokens), decoded,
     * and capped so one scanner can't fill the store with a 10KB path.
     */
    public static function normalise(string $target): string
    {
        $path = explode('?', $target, 2)[0];
        $path = explode('#', $path, 2)[0];

        if ($path === '' || $path[0] !== '/') {
            // "GET http://example.com/x HTTP/1.1" (proxy-style) or junk.
            $parsed = parse_url($path, PHP_URL_PATH);
            $path = is_string($parsed) && $parsed !== '' ? $parsed : '/';
        }

        $decoded = rawurldecode($path);

        // Keep the raw form when decoding produces bytes that aren't UTF-8.
        if (mb_check_encoding($decoded, 'UTF-8')) {
            $path = $decoded;
        }

        $path = preg_replace('/[\x00-\x1F\x7F]/u', '', $path) ?? '/';

        return mb_substr($path, 0, 200);
    }

    public static function isAsset(string $path): bool
    {
        return (bool) preg_match(self::ASSET, $path);
    }

    public static function isEvidenceAsset(string $path): bool
    {
        return (bool) preg_match(self::EVIDENCE, $path);
    }

    /**
     * Shell-style match with * as the only wildcard.
     */
    public static function matches(string $path, string $pattern): bool
    {
        $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#i';

        return (bool) preg_match($regex, $path);
    }
}
