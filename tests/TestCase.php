<?php

namespace D3Creative\BotsVsPeople\Tests;

use D3Creative\BotsVsPeople\Classification\Classifier;
use D3Creative\BotsVsPeople\Ingest\Hit;
use D3Creative\BotsVsPeople\ServiceProvider;
use D3Creative\BotsVsPeople\Support\Visitor;
use D3Creative\BotsVsPeople\Verification\IpRanges;
use Illuminate\Support\Facades\File;
use Statamic\Testing\AddonTestCase;

abstract class TestCase extends AddonTestCase
{
    protected string $addonServiceProvider = ServiceProvider::class;

    protected string $storage;

    public const CHROME = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36';

    public const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    public const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    public const GPTBOT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)';

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        // Each test gets its own storage folder, deleted afterwards.
        $this->storage = sys_get_temp_dir() . '/bots-vs-people-tests-' . bin2hex(random_bytes(4));
        foreach (['app', 'framework/cache/data', 'framework/views', 'framework/sessions', 'logs'] as $directory) {
            File::ensureDirectoryExists($this->storage . '/' . $directory);
        }
        $app->useStoragePath($this->storage);

        $app['config']->set('app.timezone', 'UTC');
        $app['config']->set('bots-vs-people.verify.enabled', true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        IpRanges::forget();

        parent::tearDown();
    }

    protected function hit(
        string $path = '/',
        string $userAgent = self::CHROME,
        string $ip = '203.0.113.10',
        int $status = 200,
        ?bool $browserSignals = null,
        ?bool $inRanges = null,
        ?int $time = null,
        string $method = 'GET',
    ): Hit {
        $time ??= strtotime('2026-11-20 12:00:00 UTC');

        return new Hit($time, $method, $path, $status, $userAgent, Visitor::hash($ip, $userAgent, gmdate('Y-m-d', $time)), $browserSignals, $inRanges);
    }

    protected function classifier(): Classifier
    {
        return Classifier::fromConfig();
    }
}
