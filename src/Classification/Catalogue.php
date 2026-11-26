<?php

namespace D3Creative\BotsVsPeople\Classification;

/**
 * The known-bot list from resources/data/bots.php, matched in order.
 */
final class Catalogue
{
    /** @var list<array{name: string, match: list<string>, category: string, operator: ?string, verify?: string}>|null */
    private static ?array $entries = null;

    /**
     * @return list<array{name: string, match: list<string>, category: string, operator: ?string, verify?: string}>
     */
    public static function entries(): array
    {
        return self::$entries ??= require __DIR__ . '/../../resources/data/bots.php';
    }

    /**
     * The first entry with a token found in the user agent.
     *
     * @return array{name: string, match: list<string>, category: string, operator: ?string, verify?: string}|null
     */
    public static function match(string $userAgent): ?array
    {
        if ($userAgent === '') {
            return null;
        }

        foreach (self::entries() as $entry) {
            foreach ($entry['match'] as $token) {
                if (stripos($userAgent, $token) !== false) {
                    return $entry;
                }
            }
        }

        return null;
    }

    /**
     * Operator for a bot name, for the reports. Null for unnamed bots.
     */
    public static function operator(string $name): ?string
    {
        foreach (self::entries() as $entry) {
            if ($entry['name'] === $name) {
                return $entry['operator'];
            }
        }

        return null;
    }
}
