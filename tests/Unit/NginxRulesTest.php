<?php

namespace D3Creative\Headcount\Tests\Unit;

use Carbon\CarbonImmutable;
use D3Creative\Headcount\Ingest\LogImporter;
use D3Creative\Headcount\Reports\NginxRules;
use D3Creative\Headcount\ServiceProvider;
use D3Creative\Headcount\Storage\DayStore;
use D3Creative\Headcount\Tests\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class NginxRulesTest extends TestCase
{
    private function importLines(array $lines): void
    {
        $file = $this->storage . '/missing.log';
        file_put_contents($file, implode("\n", $lines) . "\n");
        LogImporter::make()->importFile($file);
    }

    private function line(string $path, int $status, string $userAgent, string $ip = '198.51.100.9'): string
    {
        return "{$ip} - - [20/Nov/2026:12:00:00 +0000] \"GET {$path} HTTP/1.1\" {$status} 5 \"-\" \"{$userAgent}\"";
    }

    public function test_only_not_found_responses_to_non_humans_are_recorded(): void
    {
        $this->importLines([
            $this->line('/wp-login.php', 404, self::CHROME),
            $this->line('/.env', 404, 'python-requests/2.32.3'),
            $this->line('/gone', 410, self::GPTBOT),
            $this->line('/blocked', 444, 'python-requests/2.32.3'),
            $this->line('/about', 200, 'python-requests/2.32.3'),
            // A person following a broken link: a different problem.
            $this->line('/old-link', 404, self::IPHONE, '198.51.100.1'),
            $this->line('/site.css', 200, self::IPHONE, '198.51.100.1'),
        ]);

        $this->assertSame(['/wp-login.php' => 1, '/.env' => 1, '/gone' => 1], DayStore::read('2026-11-20')['nf']);
    }

    public function test_first_segments(): void
    {
        $this->assertSame('wp-login', NginxRules::segmentOf('/wp-login.php'));
        $this->assertSame('.git', NginxRules::segmentOf('/.git/config'));
        $this->assertSame('.env', NginxRules::segmentOf('/.env.local'));
        $this->assertSame('blog', NginxRules::segmentOf('/blog/old-post?x=1'));
        $this->assertSame('', NginxRules::segmentOf('/'));
        $this->assertNull(NginxRules::segmentOf('/{{evil}}'));
        $this->assertNull(NginxRules::segmentOf('/a b'));
        $this->assertNull(NginxRules::segmentOf('/x;return 200'));
    }

    public function test_rules_group_probes_and_never_touch_real_sections(): void
    {
        $missing = [
            '/wp-admin/' => 10,
            '/wp-admin/install' => 4,
            '/wp-login.php' => 5,
            '/.env' => 4,
            '/backup.sql' => 6,
            '/blog/an-old-post' => 7,
            '/phpmyadmin/' => 3,
            '/.git/config' => 3,
            '/rare-thing' => 1,
            '/release.zip' => 9,
            '/blog' => 3,
        ];

        $analysis = NginxRules::analyse($missing, ['blog' => true]);
        $rules = $analysis['rules'];

        $this->assertSame(['wp-admin' => 14, 'release' => 9, 'phpmyadmin' => 3, '.git' => 3], $analysis['segments']);
        $this->assertSame(['sql' => 6, 'env' => 4], $analysis['file_types']);
        $this->assertSame(5, $analysis['scripts']);

        $this->assertStringContainsString('location ~* ^/(wp-admin|release|phpmyadmin|\.git)([/.]|$) { access_log off; log_not_found off; return 444; }', $rules);
        $this->assertStringContainsString('location ~* \.(sql|env)$ { access_log off; log_not_found off; return 444; }', $rules);
        $this->assertStringContainsString('location ~* ^/(?!index\.php$).+\.(', $rules);
        $this->assertStringNotContainsString('blog', strtolower(implode("\n", array_filter(explode("\n", $rules), fn ($l) => str_starts_with($l, 'location')))));
        $this->assertStringNotContainsString('rare-thing', $rules);
        $this->assertStringNotContainsString('zip', strtolower(implode("\n", array_filter(explode("\n", $rules), fn ($l) => str_starts_with($l, 'location ~* \.')))), 'archives can be real downloads');

        $rows = collect($analysis['paths'])->keyBy('path');
        $this->assertSame('/wp-admin', $rows['/wp-admin/install']['rule']);
        $this->assertNull($rows['/blog/an-old-post']['rule']);
        $this->assertStringContainsString('redirect', $rows['/blog/an-old-post']['note']);
        $this->assertStringContainsString('A real page', $rows['/blog']['note'], 'a real path itself, not an old URL under it');
        $this->assertNull($rows['/rare-thing']['rule']);
    }

    /**
     * The suggested regexes behave as intended when run, not just look right.
     */
    public function test_the_rules_match_what_they_should_and_nothing_else(): void
    {
        $rules = NginxRules::render(['wp-admin' => 5, '.git' => 3], ['sql' => 4], 6);
        preg_match_all('/^location ~\* (\S+) \{/m', $rules, $m);
        $regexes = array_map(fn ($r) => '#' . $r . '#i', $m[1]);
        $blocked = fn (string $path) => collect($regexes)->contains(fn ($re) => preg_match($re, $path) === 1);

        foreach (['/wp-admin', '/wp-admin/', '/WP-ADMIN/setup.php', '/wp-admin.php', '/.git/config', '/db/dump.sql', '/shell.php', '/x/y.PHP5', '/cgi-bin/test.cgi'] as $path) {
            $this->assertTrue($blocked($path), "{$path} should be blocked");
        }

        foreach (['/', '/index.php', '/wp-administrator', '/blog/wp-admin-tips', '/sitemap.xml', '/about', '/.gitignore-guide', '/assets/file.sql.txt'] as $path) {
            $this->assertFalse($blocked($path), "{$path} must not be blocked");
        }
    }

    public function test_routes_and_public_files_are_protected(): void
    {
        Route::get('pricing/{plan?}', fn () => '');
        $this->app['router']->getRoutes()->refreshNameLookups();

        $protected = NginxRules::protectedSegments();

        $this->assertArrayHasKey('pricing', $protected);
        $this->assertArrayHasKey('cp', $protected);
        $this->assertArrayHasKey('vendor', $protected);
        $this->assertArrayHasKey('.well-known', $protected);
    }

    public function test_the_command_prints_rules(): void
    {
        $this->travelTo('2026-11-21 12:00:00');
        $this->importLines(array_fill(0, 4, $this->line('/wp-login.php', 404, 'python-requests/2.32.3')));

        $this->artisan('headcount:nginx-rules', ['--days' => 7])
            ->expectsOutputToContain('(?!index\.php$)')
            ->assertSuccessful();
    }

    public function test_the_missing_pages_tab_shows_missing_pages_and_rules(): void
    {
        $this->travelTo('2026-11-21 12:00:00');
        $this->app['view']->prependNamespace('statamic', __DIR__ . '/../Fixtures/views');
        $this->importLines(array_merge(
            array_fill(0, 5, $this->line('/wp-admin/', 404, 'python-requests/2.32.3')),
            [$this->line('/<script>x</script>', 404, 'python-requests/2.32.3')],
        ));

        $data = app()->getProvider(ServiceProvider::class)->utilityData(Request::create('/cp/utilities/headcount', 'GET', ['days' => 7, 'tab' => 'missing']));
        $html = (string) view('headcount::utilities.headcount', $data);

        $this->assertStringContainsString('Missing pages bots asked for', $html);
        $this->assertStringContainsString('Suggested NGINX rules', $html);
        // The rules come first and open, then what they block, then the rest.
        $this->assertLessThan(strpos($html, 'What these rules block'), strpos($html, 'Suggested NGINX rules'));
        $this->assertStringContainsString('add them to this site\'s NGINX config', $html);
        $this->assertStringContainsString('>Blocked by</th>', $html);
        $this->assertStringContainsString('Not blocked (1)', $html);
        $this->assertStringContainsString('>Why not</th>', $html);
        $this->assertStringContainsString('^/(wp-admin)([/.]|$)', $html);
        $this->assertStringNotContainsString('<script>x</script>', $html);
    }

    public function test_missing_pages_are_only_worked_out_when_their_tab_is_open(): void
    {
        $this->importLines([$this->line('/wp-admin/', 404, 'python-requests/2.32.3')]);
        $provider = app()->getProvider(ServiceProvider::class);

        $this->assertNull($provider->utilityData(Request::create('/', 'GET', ['days' => 7]))['missing']);
        $this->assertNotNull($provider->utilityData(Request::create('/', 'GET', ['days' => 7, 'tab' => 'missing']))['missing']);
    }

    public function test_hidden_files_in_public_are_not_protected(): void
    {
        $this->app->usePublicPath($this->storage . '/public');
        @mkdir(public_path(), 0777, true);
        touch(public_path('.DS_Store'));
        touch(public_path('.htaccess'));
        touch(public_path('humans.txt'));

        $protected = NginxRules::protectedSegments();

        $this->assertArrayHasKey('humans', $protected);
        $this->assertArrayHasKey('.well-known', $protected);
        $this->assertArrayNotHasKey('.ds_store', $protected);
        $this->assertArrayNotHasKey('.htaccess', $protected);

        // So a scanner asking for one gets a rule rather than "matches a real file".
        $row = NginxRules::analyse(['/.DS_Store' => 5], $protected)['paths'][0];
        $this->assertNotNull($row['rule']);
        $this->assertStringContainsString('.ds_store', strtolower($row['rule']));
        $this->assertNull($row['note']);
    }
}
