<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Recording
    |--------------------------------------------------------------------------
    |
    | Switch recording off without uninstalling. The Control Panel still shows
    | what was recorded before.
    |
    */

    'enabled' => env('HEADCOUNT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Where requests come from
    |--------------------------------------------------------------------------
    |
    | "middleware" (default) records each front-end request as Laravel handles
    | it. It works on any host, but it can't see anything your web server
    | answers without running PHP: CSS, JavaScript and images, requests your
    | server blocks, and pages served by Statamic's "full" static caching.
    |
    | "log" reads your web server's access log instead (NGINX or Apache, in
    | the standard "combined" format) and sees every request. PHP must be able
    | to read the log. See the README for how to set that up.
    |
    */

    'source' => env('HEADCOUNT_SOURCE', 'middleware'),

    'log' => [
        // Comma-separated in the env, e.g.
        // HEADCOUNT_LOG_PATHS=/var/log/nginx/example.com/access.log
        'paths' => array_values(array_filter(array_map('trim', explode(',', (string) env('HEADCOUNT_LOG_PATHS', ''))))),

        // How often the scheduler reads new lines from the log.
        'schedule' => env('HEADCOUNT_LOG_SCHEDULE', '*/10 * * * *'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Days of daily totals to keep. Older days are deleted each night.
    |
    */

    'retention_days' => (int) env('HEADCOUNT_RETENTION_DAYS', 90),

    /*
    |--------------------------------------------------------------------------
    | What to leave out
    |--------------------------------------------------------------------------
    |
    | The Control Panel is always left out. Paths use * as a wildcard and
    | match without the query string. IPs and ranges (CIDR) are compared in
    | memory and never stored, so you can leave out your own office.
    |
    */

    'exclude' => [
        'paths' => [
            '/_debugbar*',
            '/livewire*',
            '/up',
        ],
        'user_agents' => [],
        'ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('HEADCOUNT_EXCLUDE_IPS', ''))))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Probes
    |--------------------------------------------------------------------------
    |
    | Requests for these paths are vulnerability scanners, whatever user agent
    | they send: a Statamic site has no WordPress login or .env file to serve.
    | Each entry is a regular expression matched against the lowercased path.
    |
    */

    'probes' => [
        '#/\.(env|git|svn|hg|aws|ssh|docker|htaccess|htpasswd|ds_store|vscode|idea)(/|$|\.)#',
        '#/wp-(login|admin|content|includes|config|json|cron)#',
        '#/xmlrpc\.php#',
        '#/(phpmyadmin|pma|myadmin|adminer|mysql)(/|\.php|$)#',
        '#/vendor/phpunit/#',
        '#/(cgi-bin|boaform|hnap1|actuator|_ignition|telescope|solr|owa/auth|remote/login|autodiscover|ecp/)#',
        '#\.(sql|bak|old|orig|swp|save)$#',
        '#/(config|configuration|settings|database|credentials|secrets)\.(php|json|ya?ml|ini|txt)$#',
        // Statamic only ever runs PHP through index.php.
        '#(?<!/index)\.(php\d?|phtml|asp|aspx|jsp|cgi)$#',
    ],

    /*
    |--------------------------------------------------------------------------
    | Files only crawlers read
    |--------------------------------------------------------------------------
    |
    | People don't open a sitemap or robots.txt. A visitor with a browser's
    | user agent that asks for one of these is counted as a suspected bot for
    | the rest of the day, whatever headers it sends: crawlers built on a real
    | browser send those too. Each entry is a regular expression matched
    | against the lowercased path.
    |
    */

    'crawler_files' => [
        '#^/robots\.txt$#',
        '#/[^/]*sitemap[^/]*\.xml(\.gz)?$#',
        '#^/llms(-full)?\.txt$#',
        '#^/(app-)?ads\.txt$#',
    ],

    /*
    |--------------------------------------------------------------------------
    | Checking bots are who they say they are
    |--------------------------------------------------------------------------
    |
    | Anyone can send a Googlebot user agent. Google, Bing, Apple, OpenAI and
    | Perplexity publish the IP ranges their bots use, so a bot claiming to be
    | one of theirs from somewhere else is counted as a fake.
    |
    | The lists are downloaded once a week by the scheduler (never during a
    | web request). These are the only outbound requests the addon makes, and
    | they send nothing about your site. Set this to false to make none.
    |
    */

    'verify' => [
        'enabled' => env('HEADCOUNT_VERIFY', true),

        'refresh_days' => 7,

        'sources' => [
            'google' => [
                'https://developers.google.com/static/search/apis/ipranges/googlebot.json',
                'https://developers.google.com/static/search/apis/ipranges/special-crawlers.json',
                'https://developers.google.com/static/search/apis/ipranges/user-triggered-fetchers.json',
            ],
            'bing' => ['https://www.bing.com/toolbox/bingbot.json'],
            'apple' => ['https://search.developer.apple.com/applebot.json'],
            'openai-gptbot' => ['https://openai.com/gptbot.json'],
            'openai-searchbot' => ['https://openai.com/searchbot.json'],
            'openai-chatgpt-user' => ['https://openai.com/chatgpt-user.json'],
            'perplexity-bot' => ['https://www.perplexity.ai/perplexitybot.json'],
            'perplexity-user' => ['https://www.perplexity.ai/perplexity-user.json'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    |
    | Scanners request thousands of made-up paths, so each day keeps the most
    | requested paths per type of traffic and per bot, and adds the rest up.
    |
    */

    'limits' => [
        'paths_per_category' => 300,
        'paths_per_bot' => 50,
        'visitors_per_day' => 50000,
        'buffer_megabytes' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard widget and branding
    |--------------------------------------------------------------------------
    */

    'widget' => [
        'days' => 7,
    ],

    'branding' => [
        // Shows "by D3 Creative" in the utility's footer.
        'enabled' => env('HEADCOUNT_BRANDING', true),
    ],

];
