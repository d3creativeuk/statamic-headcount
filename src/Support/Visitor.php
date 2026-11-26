<?php

namespace D3Creative\BotsVsPeople\Support;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Visitor identity without storing who anyone is.
 *
 * A visitor is a hash of IP address and user agent, keyed with the app key
 * and the date. The same person gets a new, unrelated hash every day, so
 * nothing links one day's visits to the next, and the raw IP is never
 * written anywhere. This is the same approach Plausible takes.
 */
final class Visitor
{
    public static function hash(string $ip, string $userAgent, string $date): string
    {
        $key = (string) config('app.key') . '|bots-vs-people|' . $date;

        return substr(hash_hmac('sha256', $ip . '|' . $userAgent, $key), 0, 16);
    }

    /**
     * @param  list<string>  $ranges  IPs or CIDR ranges
     */
    public static function ipIn(string $ip, array $ranges): bool
    {
        if ($ranges === [] || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        try {
            return IpUtils::checkIp($ip, $ranges);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
