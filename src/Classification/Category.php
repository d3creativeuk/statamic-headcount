<?php

namespace D3Creative\Headcount\Classification;

/**
 * The kinds of traffic the addon reports on. Everything that isn't PEOPLE is
 * a bot of some sort; SUSPECT is a client that looks like a browser but
 * showed none of the signs a real browser does.
 */
final class Category
{
    public const PEOPLE = 'people';
    public const SUSPECT = 'suspect';
    public const SEARCH = 'search';
    public const AI = 'ai';
    public const SEO = 'seo';
    public const SOCIAL = 'social';
    public const MONITOR = 'monitor';
    public const TOOL = 'tool';
    public const LIBRARY = 'library';
    public const SCANNER = 'scanner';
    public const IMPOSTOR = 'impostor';
    public const OTHER = 'other';

    /**
     * Display order, labels and one-line explanations.
     */
    public const ALL = [
        self::PEOPLE => ['label' => 'Humans', 'help' => 'Real browsers that behaved like one.'],
        self::SUSPECT => ['label' => 'Suspected bots', 'help' => 'Looked like a browser but showed none of the signs a real one does, or asked for a sitemap or robots.txt.'],
        self::SEARCH => ['label' => 'Search engines', 'help' => 'Googlebot, Bingbot, Applebot and other search crawlers.'],
        self::AI => ['label' => 'AI crawlers', 'help' => 'AI training crawlers and assistants fetching pages for an answer.'],
        self::SEO => ['label' => 'SEO tools', 'help' => 'Ahrefs, Semrush, Moz and similar backlink and audit crawlers.'],
        self::SOCIAL => ['label' => 'Link previews', 'help' => 'Fetched when someone shares a link on social media or in chat.'],
        self::MONITOR => ['label' => 'Uptime monitors', 'help' => 'Services checking the site is up.'],
        self::TOOL => ['label' => 'Testing tools', 'help' => 'Lighthouse, GTmetrix, validators and headless browsers.'],
        self::LIBRARY => ['label' => 'Scripts', 'help' => 'curl, Python, Go and other HTTP libraries, or no user agent at all.'],
        self::SCANNER => ['label' => 'Vulnerability scanners', 'help' => 'Probing for files and admin pages a Statamic site doesn\'t have.'],
        self::IMPOSTOR => ['label' => 'Fake bots', 'help' => 'Claimed to be a search or AI bot from outside its published IP ranges.'],
        self::OTHER => ['label' => 'Other bots', 'help' => 'Said they were a bot, but aren\'t one this addon knows by name.'],
    ];

    public static function label(string $category): string
    {
        return self::ALL[$category]['label'] ?? ucfirst($category);
    }

    public static function help(string $category): string
    {
        return self::ALL[$category]['help'] ?? '';
    }

    public static function isBot(string $category): bool
    {
        return $category !== self::PEOPLE && $category !== self::SUSPECT;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }
}
