<?php

namespace D3Creative\Headcount\Reports;

use Carbon\CarbonImmutable;
use D3Creative\Headcount\Storage\DayStore;

/**
 * Paths bots asked for that don't exist (404 or 410), and NGINX rules that
 * would stop them reaching PHP at all.
 *
 * Requests a web server already blocks never reach Headcount (the middleware
 * never runs, and a blocked location usually has access_log off), so this
 * list is exactly what's still getting through.
 *
 * Every suggestion is for review, never applied automatically. Three kinds:
 *
 *  - First path segments (/wp-admin, /.env): blocks /seg, /seg/… and /seg.…,
 *    so never for a segment any real page, term, route or public file starts
 *    with.
 *  - File types no Statamic site serves (.sql, .bak, .env…), anywhere.
 *  - PHP files other than /index.php, which is how Statamic runs: the rule's
 *    lookahead never matches /index.php, so the front controller is safe.
 */
final class NginxRules
{
    /** File types a Statamic site never serves. Archives (.zip, .gz) are left out: they can be real downloads. */
    public const FILE_TYPES = ['sql', 'sqlite', 'sqlite3', 'db', 'bak', 'backup', 'old', 'orig', 'save', 'swp', 'swo', 'tmp', 'env', 'log', 'ini', 'conf', 'cfg', 'sh', 'bash', 'yml', 'yaml', 'pem', 'key'];

    public const SCRIPT_TYPES = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'asp', 'aspx', 'jsp', 'cgi'];

    /** Never suggested, whatever the site's content: Statamic, Laravel and browser paths. */
    private const ALWAYS_PROTECTED = ['', 'cp', '!', 'img', 'vendor', 'build', 'assets', 'storage', 'css', 'js', 'fonts', 'favicon', 'robots', 'sitemap', 'index', '.well-known', 'apple-touch-icon', 'manifest', 'site', 'livewire', 'up', 'broadcasting', 'sanctum'];

    public const MIN_REQUESTS = 3;

    /**
     * @return array<string, int> path => requests, most first
     */
    public static function missing(int $days, ?CarbonImmutable $end = null): array
    {
        $end = ($end ?? CarbonImmutable::now((string) config('app.timezone', 'UTC')))->startOfDay();
        $paths = [];

        for ($date = $end->subDays(max(1, $days) - 1); $date->lte($end); $date = $date->addDay()) {
            if (! is_file(DayStore::file($date->toDateString()))) {
                continue;
            }

            foreach ((array) (DayStore::read($date->toDateString())['nf'] ?? []) as $path => $count) {
                if ($path !== DayStore::OTHER_PATHS) {
                    $paths[(string) $path] = ($paths[(string) $path] ?? 0) + (int) $count;
                }
            }
        }

        arsort($paths);

        return $paths;
    }

    /**
     * First path segments that belong to something real on this site:
     * entries, terms, Laravel routes and files in public/, plus the fixed
     * list above. Lowercased.
     *
     * @return array<string, true>
     */
    public static function protectedSegments(): array
    {
        $segments = array_fill_keys(self::ALWAYS_PROTECTED, true);
        $segments[strtolower(trim((string) config('statamic.cp.route', 'cp'), '/'))] = true;
        $segments[strtolower(trim((string) config('statamic.routes.action', '!'), '/'))] = true;
        $segments[strtolower(trim((string) config('statamic.assets.image_manipulation.route', 'img'), '/'))] = true;

        $add = function (?string $uri) use (&$segments) {
            if ($uri !== null && ($segment = self::segmentOf($uri)) !== null) {
                $segments[$segment] = true;
            }
        };

        try {
            foreach (\Statamic\Facades\Entry::all() as $entry) {
                $add($entry->uri());
            }
        } catch (\Throwable $e) {
            // Without entries, every segment is still checked against the rest.
        }

        try {
            foreach (\Statamic\Facades\Term::all() as $term) {
                $add($term->uri());
            }
        } catch (\Throwable $e) {
        }

        try {
            foreach (app('router')->getRoutes() as $route) {
                if (! str_starts_with($route->uri(), '{')) {
                    $add('/' . $route->uri());
                }
            }
        } catch (\Throwable $e) {
        }

        // Hidden files aren't pages: .DS_Store, .htaccess and .user.ini are
        // there for the Mac, Apache or PHP, and a scanner asking for one is
        // exactly what a rule should stop. .well-known, the one hidden folder
        // meant to be served, is in the fixed list.
        foreach (@scandir(public_path()) ?: [] as $file) {
            if (! str_starts_with($file, '.')) {
                $add('/' . $file);
            }
        }

        unset($segments['']);

        return $segments;
    }

    /**
     * @param  array<string, int>  $missing  path => requests
     * @param  array<string, true>  $protected  from protectedSegments()
     * @return array{paths: list<array{path: string, count: int, rule: ?string, note: ?string}>, segments: array<string, int>, file_types: array<string, int>, scripts: int, rules: ?string}
     */
    public static function analyse(array $missing, array $protected, int $min = self::MIN_REQUESTS, int $days = 30): array
    {
        $segments = [];
        $fileTypes = [];
        $scripts = 0;
        $kinds = [];

        foreach ($missing as $path => $count) {
            $kinds[$path] = self::kind((string) $path, $protected);

            match ($kinds[$path]['rule']) {
                'file' => $fileTypes[$kinds[$path]['key']] = ($fileTypes[$kinds[$path]['key']] ?? 0) + $count,
                'script' => $scripts += $count,
                'segment' => $segments[$kinds[$path]['key']] = ($segments[$kinds[$path]['key']] ?? 0) + $count,
                default => null,
            };
        }

        $segments = array_filter($segments, fn ($count) => $count >= $min);
        $fileTypes = array_filter($fileTypes, fn ($count) => $count >= $min);
        $scripts = $scripts >= $min ? $scripts : 0;
        arsort($segments);
        arsort($fileTypes);

        $paths = [];

        foreach ($missing as $path => $count) {
            $kind = $kinds[$path];
            $rule = match ($kind['rule']) {
                'file' => isset($fileTypes[$kind['key']]) ? 'File type .' . $kind['key'] : null,
                'script' => $scripts > 0 ? 'PHP and script files' : null,
                'segment' => isset($segments[$kind['key']]) ? '/' . $kind['key'] : null,
                default => null,
            };

            $note = $rule === null ? match ($kind['rule']) {
                'real' => $kind['nested'] ?? false
                    ? 'Under a real section of your site. An old URL? A redirect may suit it better.'
                    : 'Matches a real page, route or file on your site, so no rule is suggested.',
                'unsafe' => 'Not a path NGINX rules can safely match.',
                default => 'Fewer than ' . $min . ' requests across the paths it would share a rule with.',
            } : null;

            $paths[] = ['path' => (string) $path, 'count' => (int) $count, 'rule' => $rule, 'note' => $note];
        }

        return [
            'paths' => $paths,
            'segments' => $segments,
            'file_types' => $fileTypes,
            'scripts' => $scripts,
            'rules' => self::render($segments, $fileTypes, $scripts, $days),
        ];
    }

    public static function forPeriod(int $days, ?CarbonImmutable $end = null): array
    {
        $missing = self::missing($days, $end);

        return self::analyse($missing, $missing === [] ? [] : self::protectedSegments(), self::MIN_REQUESTS, $days);
    }

    /**
     * @param  array<string, true>  $protected
     * @return array{rule: string, key: ?string, nested?: bool}
     */
    private static function kind(string $path, array $protected): array
    {
        $lower = strtolower($path);

        if (strtolower(rtrim($lower, '/')) === '/index.php') {
            return ['rule' => 'real', 'key' => null, 'nested' => false];
        }

        $last = basename($lower);
        $extension = str_contains(ltrim($last, '.'), '.') ? substr($last, strrpos($last, '.') + 1) : null;

        // A dotfile on its own (/.env) is a file type too.
        if ($extension === null && str_starts_with($last, '.') && in_array(substr($last, 1), self::FILE_TYPES, true)) {
            $extension = substr($last, 1);
        }

        if ($extension !== null && in_array($extension, self::FILE_TYPES, true)) {
            return ['rule' => 'file', 'key' => $extension];
        }

        if ($extension !== null && in_array($extension, self::SCRIPT_TYPES, true)) {
            return ['rule' => 'script', 'key' => null];
        }

        $segment = self::segmentOf($lower);

        if ($segment === null) {
            return ['rule' => 'unsafe', 'key' => null];
        }

        if (isset($protected[$segment])) {
            return ['rule' => 'real', 'key' => $segment, 'nested' => str_contains(trim($lower, '/'), '/')];
        }

        return ['rule' => 'segment', 'key' => $segment];
    }

    /**
     * "/wp-login.php" → "wp-login", "/.git/config" → ".git", "/blog/x" →
     * "blog". Null for anything an NGINX regex can't safely hold.
     */
    public static function segmentOf(string $uri): ?string
    {
        $first = strtolower(explode('/', ltrim(explode('?', $uri, 2)[0], '/'), 2)[0]);

        if ($first === '') {
            return '';
        }

        // Up to the first dot after the first character, so /.env.local is
        // ".env" and /wp-login.php is "wp-login".
        $dot = strpos($first, '.', 1);
        $segment = $dot === false ? $first : substr($first, 0, $dot);

        return preg_match('/^\.?[a-z0-9][a-z0-9_~-]*$/', $segment) ? $segment : null;
    }

    /**
     * NGINX config in the same shape as a hand-written scanner-blocks.conf:
     * return 444 closes the connection without a response, and logging is
     * off so blocked noise doesn't fill the log.
     *
     * @param  array<string, int>  $segments
     * @param  array<string, int>  $fileTypes
     */
    public static function render(array $segments, array $fileTypes, int $scripts, int $days = 30): ?string
    {
        if ($segments === [] && $fileTypes === [] && $scripts === 0) {
            return null;
        }

        $action = '{ access_log off; log_not_found off; return 444; }';
        $lines = [
            '# Suggested by Headcount from the last ' . $days . ' days: paths bots asked for that',
            "# don't exist on this site. Review every line: make sure none of these could",
            '# become a real page. Then add them to the site\'s server block, above the PHP',
            '# location, and test with: sudo nginx -t && sudo systemctl reload nginx',
        ];

        foreach (array_chunk($segments, 8, true) as $chunk) {
            $lines[] = '';
            $lines[] = '# ' . implode(', ', array_map(fn ($segment, $count) => "/{$segment} ({$count})", array_keys($chunk), $chunk));
            $lines[] = 'location ~* ^/(' . implode('|', array_map(fn ($segment) => str_replace('.', '\.', $segment), array_keys($chunk))) . ')([/.]|$) ' . $action;
        }

        if ($fileTypes !== []) {
            $lines[] = '';
            $lines[] = '# Backup, config and secret files: ' . implode(', ', array_map(fn ($type, $count) => ".{$type} ({$count})", array_keys($fileTypes), $fileTypes));
            $lines[] = 'location ~* \.(' . implode('|', array_keys($fileTypes)) . ')$ ' . $action;
        }

        if ($scripts > 0) {
            $lines[] = '';
            $lines[] = "# PHP and other script files ({$scripts} requests). Statamic only runs PHP through";
            $lines[] = '# /index.php, which the lookahead leaves alone.';
            $lines[] = 'location ~* ^/(?!index\.php$).+\.(' . implode('|', ['php\d?', 'phtml', 'phar', 'asp', 'aspx', 'jsp', 'cgi']) . ')$ ' . $action;
        }

        return implode("\n", $lines) . "\n";
    }
}
