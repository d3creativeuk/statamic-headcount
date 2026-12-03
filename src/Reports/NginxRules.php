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
 *  - File types no Statamic site serves (.sql, .bak, .env…), anywhere,
 *    unless this one does serve a file of that type.
 *  - PHP files other than /index.php, which is how Statamic runs: the rule's
 *    lookahead never matches /index.php, so the front controller is safe.
 *
 * If the site's content can't be loaded to check against, no rule is
 * suggested at all: a rule worked out without that check could block a real
 * page.
 */
final class NginxRules
{
    /** File types a Statamic site never serves. Archives (.zip, .gz) are left out: they can be real downloads. */
    public const FILE_TYPES = ['sql', 'sqlite', 'sqlite3', 'db', 'bak', 'backup', 'old', 'orig', 'save', 'swp', 'swo', 'tmp', 'env', 'log', 'ini', 'conf', 'cfg', 'sh', 'bash', 'yml', 'yaml', 'pem', 'key'];

    public const SCRIPT_TYPES = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'asp', 'aspx', 'jsp', 'cgi'];

    /** Never suggested, whatever the site's content: Statamic, Laravel and browser paths. */
    private const ALWAYS_PROTECTED = ['', 'cp', '!', 'img', 'vendor', 'build', 'assets', 'storage', 'css', 'js', 'fonts', 'favicon', 'robots', 'sitemap', 'index', '.well-known', 'apple-touch-icon', 'manifest', 'site', 'livewire', 'up', 'broadcasting', 'sanctum'];

    public const MIN_REQUESTS = 3;

    /** How many files and folders in public/ servedFileTypes() looks at before giving up. */
    public const PUBLIC_FILE_LIMIT = 50000;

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
     * each site's own address (/fr on a multisite install), entries, terms,
     * asset containers, Laravel routes and files in public/, plus the fixed
     * list above. Lowercased.
     *
     * Throws if any of it can't be loaded, rather than leaving it out: a
     * segment missing from this list can be suggested as a rule.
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

        // An entry's uri() leaves out its site's address: a French page at
        // /fr/contact has the URI /contact. So each site's prefix is
        // protected on its own, or /fr would look like nothing real.
        foreach (\Statamic\Facades\Site::all() as $site) {
            $add(self::pathOf($site->url()));
        }

        foreach (\Statamic\Facades\Entry::all() as $entry) {
            $add($entry->uri());
        }

        foreach (\Statamic\Facades\Term::all() as $term) {
            $add($term->uri());
        }

        foreach (\Statamic\Facades\AssetContainer::all() as $container) {
            $add(self::pathOf($container->url()));
        }

        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), '{')) {
                $add('/' . $route->uri());
            }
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
     * The FILE_TYPES this site really serves, from files anywhere in
     * public/ and in every asset container: a .key can be a Keynote
     * download, a .yaml a public openapi.yaml. Hidden files don't count
     * (a scanner asking for /.env is what a rule should stop). If public/
     * is too big to look through, every type counts as served, so no
     * file-type rule is suggested.
     *
     * Throws if an asset container can't be listed.
     *
     * @return array<string, true>
     */
    public static function servedFileTypes(int $limit = self::PUBLIC_FILE_LIMIT): array
    {
        $types = array_fill_keys(self::FILE_TYPES, true);
        $served = [];

        $note = function (string $path) use ($types, &$served) {
            $name = strtolower(basename($path));
            $extension = pathinfo($name, PATHINFO_EXTENSION);

            if (! str_starts_with($name, '.') && isset($types[$extension])) {
                $served[$extension] = true;
            }
        };

        $budget = $limit;
        $seen = [];

        if (! self::walk(public_path(), $note, $budget, $seen)) {
            return $types;
        }

        foreach (\Statamic\Facades\AssetContainer::all() as $container) {
            foreach ($container->files() as $path) {
                $note((string) $path);
            }
        }

        return $served;
    }

    /**
     * Calls $file for each file under $directory, following linked folders
     * (public/storage) once each. Hidden folders are skipped, except
     * .well-known. False if the budget ran out.
     *
     * @param  array<string, true>  $seen  real paths already walked
     */
    private static function walk(string $directory, callable $file, int &$budget, array &$seen): bool
    {
        $real = realpath($directory);

        if ($real === false || isset($seen[$real])) {
            return true;
        }

        $seen[$real] = true;

        foreach (@scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            if (--$budget < 0) {
                return false;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $name;

            if (is_dir($path)) {
                if ((! str_starts_with($name, '.') || $name === '.well-known') && ! self::walk($path, $file, $budget, $seen)) {
                    return false;
                }
            } else {
                $file($path);
            }
        }

        return true;
    }

    /** The path of a site's or container's URL ("https://example.com/fr/" → "/fr/"), or null. */
    private static function pathOf(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) ? '/' . ltrim($path, '/') : null;
    }

    /**
     * @param  array<string, int>  $missing  path => requests
     * @param  ?array<string, true>  $protected  from protectedSegments(), or null if it couldn't be worked out: then nothing gets a rule
     * @param  array<string, true>  $served  from servedFileTypes()
     * @return array{paths: list<array{path: string, count: int, rule: ?string, note: ?string}>, segments: array<string, int>, file_types: array<string, int>, scripts: int, rules: ?string, checked: bool}
     */
    public static function analyse(array $missing, ?array $protected, int $min = self::MIN_REQUESTS, int $days = 30, array $served = []): array
    {
        if ($protected === null) {
            return [
                'paths' => array_map(fn ($path, $count) => ['path' => (string) $path, 'count' => (int) $count, 'rule' => null, 'note' => 'Not checked: your site\'s pages couldn\'t be loaded.'], array_keys($missing), $missing),
                'segments' => [],
                'file_types' => [],
                'scripts' => 0,
                'rules' => null,
                'checked' => false,
            ];
        }

        $segments = [];
        $fileTypes = [];
        $scripts = 0;
        $kinds = [];

        foreach ($missing as $path => $count) {
            $kinds[$path] = self::kind((string) $path, $protected, $served);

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

            // Why a path has no rule, shown under "Why not".
            $note = $rule === null ? match ($kind['rule']) {
                'real' => $kind['nested'] ?? false
                    ? 'Under a real section of your site. An old URL? A redirect may suit it better.'
                    : 'A real page, route or file on your site.',
                'unsafe' => 'NGINX can\'t safely match this path.',
                default => 'Fewer than ' . $min . ' requests so far.',
            } : null;

            $paths[] = ['path' => (string) $path, 'count' => (int) $count, 'rule' => $rule, 'note' => $note];
        }

        return [
            'paths' => $paths,
            'segments' => $segments,
            'file_types' => $fileTypes,
            'scripts' => $scripts,
            'rules' => self::render($segments, $fileTypes, $scripts, $days),
            'checked' => true,
        ];
    }

    /**
     * Missing pages for the period and the rules for them. If the site's
     * content can't be loaded, the error is reported and no rule is
     * suggested ('checked' is false).
     */
    public static function forPeriod(int $days, ?CarbonImmutable $end = null, int $min = self::MIN_REQUESTS): array
    {
        $missing = self::missing($days, $end);
        $protected = [];
        $served = [];

        if ($missing !== []) {
            try {
                $protected = self::protectedSegments();
                $served = self::servedFileTypes();
            } catch (\Throwable $e) {
                report($e);
                $protected = null;
            }
        }

        return self::analyse($missing, $protected, $min, $days, $served);
    }

    /**
     * @param  array<string, true>  $protected
     * @param  array<string, true>  $served
     * @return array{rule: string, key: ?string, nested?: bool}
     */
    private static function kind(string $path, array $protected, array $served = []): array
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

        // A type the site serves gets no file-type rule. The path can still
        // get a first-segment rule below, which only blocks its own name.
        if ($extension !== null && in_array($extension, self::FILE_TYPES, true) && ! isset($served[$extension])) {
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
