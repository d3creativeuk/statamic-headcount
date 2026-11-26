<?php

/*
|--------------------------------------------------------------------------
| Known bots
|--------------------------------------------------------------------------
|
| Matched in order against the user agent, case-insensitively. The first
| entry with any matching token wins, so specific names come before generic
| ones (e.g. "Googlebot-Image" is still Googlebot, and "AdsBot-Google" must
| come before "Googlebot" would match nothing else).
|
| category: search, ai, seo, social, monitor, tool, library, scanner
| verify:   a key of bots-vs-people.verify.sources. When set, a request from
|           outside that operator's published IP ranges counts as a fake.
|
| Sources: each operator's own crawler documentation.
|
*/

return [

    // AI crawlers and assistants. Before search engines: several share an
    // operator with a search crawler but are a separate bot.
    ['name' => 'GPTBot', 'match' => ['GPTBot'], 'category' => 'ai', 'operator' => 'OpenAI', 'verify' => 'openai-gptbot'],
    ['name' => 'OAI-SearchBot', 'match' => ['OAI-SearchBot'], 'category' => 'ai', 'operator' => 'OpenAI', 'verify' => 'openai-searchbot'],
    ['name' => 'ChatGPT-User', 'match' => ['ChatGPT-User'], 'category' => 'ai', 'operator' => 'OpenAI', 'verify' => 'openai-chatgpt-user'],
    ['name' => 'ClaudeBot', 'match' => ['ClaudeBot', 'anthropic-ai'], 'category' => 'ai', 'operator' => 'Anthropic'],
    ['name' => 'Claude-User', 'match' => ['Claude-User'], 'category' => 'ai', 'operator' => 'Anthropic'],
    ['name' => 'Claude-SearchBot', 'match' => ['Claude-SearchBot'], 'category' => 'ai', 'operator' => 'Anthropic'],
    ['name' => 'PerplexityBot', 'match' => ['PerplexityBot'], 'category' => 'ai', 'operator' => 'Perplexity', 'verify' => 'perplexity-bot'],
    ['name' => 'Perplexity-User', 'match' => ['Perplexity-User'], 'category' => 'ai', 'operator' => 'Perplexity', 'verify' => 'perplexity-user'],
    ['name' => 'Meta AI crawler', 'match' => ['meta-externalagent'], 'category' => 'ai', 'operator' => 'Meta'],
    ['name' => 'Meta AI fetcher', 'match' => ['meta-externalfetcher'], 'category' => 'ai', 'operator' => 'Meta'],
    ['name' => 'Google-CloudVertexBot', 'match' => ['Google-CloudVertexBot'], 'category' => 'ai', 'operator' => 'Google', 'verify' => 'google'],
    ['name' => 'Amazonbot', 'match' => ['Amazonbot'], 'category' => 'ai', 'operator' => 'Amazon'],
    ['name' => 'Bytespider', 'match' => ['Bytespider'], 'category' => 'ai', 'operator' => 'ByteDance'],
    ['name' => 'CCBot', 'match' => ['CCBot'], 'category' => 'ai', 'operator' => 'Common Crawl'],
    ['name' => 'cohere-ai', 'match' => ['cohere-ai', 'cohere-training-data-crawler'], 'category' => 'ai', 'operator' => 'Cohere'],
    ['name' => 'MistralAI-User', 'match' => ['MistralAI-User'], 'category' => 'ai', 'operator' => 'Mistral'],
    ['name' => 'DuckAssistBot', 'match' => ['DuckAssistBot'], 'category' => 'ai', 'operator' => 'DuckDuckGo'],
    ['name' => 'YouBot', 'match' => ['YouBot'], 'category' => 'ai', 'operator' => 'You.com'],
    ['name' => 'AI2Bot', 'match' => ['AI2Bot', 'Ai2Bot-Dolma'], 'category' => 'ai', 'operator' => 'Allen Institute for AI'],
    ['name' => 'Diffbot', 'match' => ['Diffbot'], 'category' => 'ai', 'operator' => 'Diffbot'],
    ['name' => 'PanguBot', 'match' => ['PanguBot'], 'category' => 'ai', 'operator' => 'Huawei'],
    ['name' => 'Timpibot', 'match' => ['Timpibot'], 'category' => 'ai', 'operator' => 'Timpi'],
    ['name' => 'ImagesiftBot', 'match' => ['ImagesiftBot'], 'category' => 'ai', 'operator' => 'ImageSift'],
    ['name' => 'Kangaroo Bot', 'match' => ['Kangaroo Bot'], 'category' => 'ai', 'operator' => 'Kangaroo LLM'],
    ['name' => 'omgili', 'match' => ['omgili'], 'category' => 'ai', 'operator' => 'Webz.io'],

    // Search engines
    ['name' => 'Google-InspectionTool', 'match' => ['Google-InspectionTool'], 'category' => 'search', 'operator' => 'Google', 'verify' => 'google'],
    ['name' => 'AdsBot-Google', 'match' => ['AdsBot-Google'], 'category' => 'search', 'operator' => 'Google', 'verify' => 'google'],
    ['name' => 'Mediapartners-Google', 'match' => ['Mediapartners-Google'], 'category' => 'search', 'operator' => 'Google', 'verify' => 'google'],
    ['name' => 'Storebot-Google', 'match' => ['Storebot-Google'], 'category' => 'search', 'operator' => 'Google', 'verify' => 'google'],
    ['name' => 'GoogleOther', 'match' => ['GoogleOther'], 'category' => 'search', 'operator' => 'Google', 'verify' => 'google'],
    ['name' => 'Google Favicon', 'match' => ['Google Favicon'], 'category' => 'search', 'operator' => 'Google', 'verify' => 'google'],
    ['name' => 'FeedFetcher-Google', 'match' => ['FeedFetcher-Google'], 'category' => 'search', 'operator' => 'Google', 'verify' => 'google'],
    ['name' => 'Googlebot', 'match' => ['Googlebot'], 'category' => 'search', 'operator' => 'Google', 'verify' => 'google'],
    ['name' => 'Bingbot', 'match' => ['bingbot', 'BingPreview', 'adidxbot', 'MicrosoftPreview'], 'category' => 'search', 'operator' => 'Microsoft', 'verify' => 'bing'],
    ['name' => 'Applebot', 'match' => ['Applebot'], 'category' => 'search', 'operator' => 'Apple', 'verify' => 'apple'],
    ['name' => 'DuckDuckBot', 'match' => ['DuckDuckBot', 'DuckDuckGo-Favicons-Bot'], 'category' => 'search', 'operator' => 'DuckDuckGo'],
    ['name' => 'YandexBot', 'match' => ['YandexBot', 'YandexImages', 'YandexMobileBot', 'YandexRenderResourcesBot', 'YandexAccessibilityBot'], 'category' => 'search', 'operator' => 'Yandex'],
    ['name' => 'Baiduspider', 'match' => ['Baiduspider'], 'category' => 'search', 'operator' => 'Baidu'],
    ['name' => 'PetalBot', 'match' => ['PetalBot'], 'category' => 'search', 'operator' => 'Huawei'],
    ['name' => 'SeznamBot', 'match' => ['SeznamBot'], 'category' => 'search', 'operator' => 'Seznam'],
    ['name' => 'Qwant', 'match' => ['Qwantbot', 'Qwantify'], 'category' => 'search', 'operator' => 'Qwant'],
    ['name' => 'Yeti', 'match' => ['Yeti/'], 'category' => 'search', 'operator' => 'Naver'],
    ['name' => 'Sogou', 'match' => ['Sogou web spider'], 'category' => 'search', 'operator' => 'Sogou'],
    ['name' => 'MojeekBot', 'match' => ['MojeekBot'], 'category' => 'search', 'operator' => 'Mojeek'],
    ['name' => 'Ecosia', 'match' => ['EcosiaBot'], 'category' => 'search', 'operator' => 'Ecosia'],
    ['name' => 'Brave Search', 'match' => ['Bravebot'], 'category' => 'search', 'operator' => 'Brave'],
    ['name' => 'Slurp', 'match' => ['Yahoo! Slurp'], 'category' => 'search', 'operator' => 'Yahoo'],

    // SEO and marketing tools
    ['name' => 'AhrefsBot', 'match' => ['AhrefsBot', 'AhrefsSiteAudit'], 'category' => 'seo', 'operator' => 'Ahrefs'],
    ['name' => 'SemrushBot', 'match' => ['SemrushBot', 'SiteAuditBot', 'SplitSignalBot'], 'category' => 'seo', 'operator' => 'Semrush'],
    ['name' => 'MJ12bot', 'match' => ['MJ12bot'], 'category' => 'seo', 'operator' => 'Majestic'],
    ['name' => 'Moz', 'match' => ['DotBot', 'rogerbot'], 'category' => 'seo', 'operator' => 'Moz'],
    ['name' => 'Screaming Frog', 'match' => ['Screaming Frog'], 'category' => 'seo', 'operator' => 'Screaming Frog'],
    ['name' => 'Sitebulb', 'match' => ['Sitebulb'], 'category' => 'seo', 'operator' => 'Sitebulb'],
    ['name' => 'serpstatbot', 'match' => ['serpstatbot'], 'category' => 'seo', 'operator' => 'Serpstat'],
    ['name' => 'DataForSeoBot', 'match' => ['DataForSeoBot'], 'category' => 'seo', 'operator' => 'DataForSEO'],
    ['name' => 'BLEXBot', 'match' => ['BLEXBot'], 'category' => 'seo', 'operator' => 'WebMeUp'],
    ['name' => 'Barkrowler', 'match' => ['Barkrowler'], 'category' => 'seo', 'operator' => 'Babbar'],
    ['name' => 'SEOkicks', 'match' => ['SEOkicks'], 'category' => 'seo', 'operator' => 'SEOkicks'],
    ['name' => 'Seekport', 'match' => ['SeekportBot'], 'category' => 'seo', 'operator' => 'Seekport'],
    ['name' => 'Siteimprove', 'match' => ['Siteimprove'], 'category' => 'seo', 'operator' => 'Siteimprove'],
    ['name' => 'Sistrix', 'match' => ['SISTRIX'], 'category' => 'seo', 'operator' => 'Sistrix'],

    // Link previews, when someone shares a URL
    ['name' => 'Facebook', 'match' => ['facebookexternalhit', 'Facebot', 'facebookcatalog'], 'category' => 'social', 'operator' => 'Meta'],
    ['name' => 'LinkedIn', 'match' => ['LinkedInBot'], 'category' => 'social', 'operator' => 'LinkedIn'],
    ['name' => 'X', 'match' => ['Twitterbot'], 'category' => 'social', 'operator' => 'X'],
    ['name' => 'Bluesky', 'match' => ['Bluesky Cardyb', 'Cardyb'], 'category' => 'social', 'operator' => 'Bluesky'],
    ['name' => 'Mastodon', 'match' => ['Mastodon/'], 'category' => 'social', 'operator' => 'Mastodon'],
    ['name' => 'Slack', 'match' => ['Slackbot'], 'category' => 'social', 'operator' => 'Slack'],
    ['name' => 'Discord', 'match' => ['Discordbot'], 'category' => 'social', 'operator' => 'Discord'],
    ['name' => 'Microsoft Teams', 'match' => ['SkypeUriPreview', 'MicrosoftPreview/Teams'], 'category' => 'social', 'operator' => 'Microsoft'],
    ['name' => 'WhatsApp', 'match' => ['WhatsApp'], 'category' => 'social', 'operator' => 'Meta'],
    ['name' => 'Telegram', 'match' => ['TelegramBot'], 'category' => 'social', 'operator' => 'Telegram'],
    ['name' => 'Pinterest', 'match' => ['Pinterestbot'], 'category' => 'social', 'operator' => 'Pinterest'],
    ['name' => 'Reddit', 'match' => ['redditbot'], 'category' => 'social', 'operator' => 'Reddit'],
    ['name' => 'Google Docs preview', 'match' => ['GoogleDocs', 'Google-Apps-Script'], 'category' => 'social', 'operator' => 'Google'],
    ['name' => 'Iframely', 'match' => ['Iframely'], 'category' => 'social', 'operator' => 'Iframely'],
    ['name' => 'Embedly', 'match' => ['Embedly'], 'category' => 'social', 'operator' => 'Embedly'],

    // Uptime monitors
    ['name' => 'UptimeRobot', 'match' => ['UptimeRobot'], 'category' => 'monitor', 'operator' => 'UptimeRobot'],
    ['name' => 'Pingdom', 'match' => ['Pingdom'], 'category' => 'monitor', 'operator' => 'SolarWinds'],
    ['name' => 'StatusCake', 'match' => ['StatusCake'], 'category' => 'monitor', 'operator' => 'StatusCake'],
    ['name' => 'Better Stack', 'match' => ['Better Uptime', 'Better Stack', 'BetterStack'], 'category' => 'monitor', 'operator' => 'Better Stack'],
    ['name' => 'Oh Dear', 'match' => ['OhDear', 'Oh Dear'], 'category' => 'monitor', 'operator' => 'Oh Dear'],
    ['name' => 'Site24x7', 'match' => ['Site24x7'], 'category' => 'monitor', 'operator' => 'Zoho'],
    ['name' => 'Uptime Kuma', 'match' => ['Uptime-Kuma'], 'category' => 'monitor', 'operator' => 'Uptime Kuma'],
    ['name' => 'Freshping', 'match' => ['Freshping'], 'category' => 'monitor', 'operator' => 'Freshworks'],
    ['name' => 'HetrixTools', 'match' => ['HetrixTools'], 'category' => 'monitor', 'operator' => 'HetrixTools'],
    ['name' => 'NodePing', 'match' => ['NodePing'], 'category' => 'monitor', 'operator' => 'NodePing'],
    ['name' => 'updown.io', 'match' => ['updown.io'], 'category' => 'monitor', 'operator' => 'updown.io'],
    ['name' => 'Checkly', 'match' => ['Checkly'], 'category' => 'monitor', 'operator' => 'Checkly'],
    ['name' => 'Datadog', 'match' => ['Datadog'], 'category' => 'monitor', 'operator' => 'Datadog'],
    ['name' => 'New Relic', 'match' => ['NewRelicPinger', 'New Relic Synthetics'], 'category' => 'monitor', 'operator' => 'New Relic'],
    ['name' => 'Cronitor', 'match' => ['Cronitor'], 'category' => 'monitor', 'operator' => 'Cronitor'],
    ['name' => 'Laravel Forge', 'match' => ['Forge Heartbeat', 'Laravel Forge'], 'category' => 'monitor', 'operator' => 'Laravel'],

    // Testing and performance tools
    ['name' => 'Lighthouse', 'match' => ['Chrome-Lighthouse'], 'category' => 'tool', 'operator' => 'Google'],
    ['name' => 'GTmetrix', 'match' => ['GTmetrix'], 'category' => 'tool', 'operator' => 'GTmetrix'],
    ['name' => 'WebPageTest', 'match' => ['PTST/', 'WebPageTest'], 'category' => 'tool', 'operator' => 'Catchpoint'],
    ['name' => 'W3C validators', 'match' => ['W3C_Validator', 'W3C-checklink', 'Validator.nu', 'W3C_CSS_Validator'], 'category' => 'tool', 'operator' => 'W3C'],
    ['name' => 'Headless browser', 'match' => ['HeadlessChrome', 'PhantomJS', 'Puppeteer', 'Playwright', 'Electron/'], 'category' => 'tool', 'operator' => null],

    // Vulnerability scanners that say what they are
    ['name' => 'Censys', 'match' => ['CensysInspect'], 'category' => 'scanner', 'operator' => 'Censys'],
    ['name' => 'Palo Alto Expanse', 'match' => ['Expanse, a Palo Alto Networks'], 'category' => 'scanner', 'operator' => 'Palo Alto Networks'],
    ['name' => 'InternetMeasurement', 'match' => ['InternetMeasurement'], 'category' => 'scanner', 'operator' => 'Driftnet'],
    ['name' => 'zgrab', 'match' => ['zgrab'], 'category' => 'scanner', 'operator' => null],
    ['name' => 'Nuclei', 'match' => ['Nuclei'], 'category' => 'scanner', 'operator' => 'ProjectDiscovery'],
    ['name' => 'Nmap', 'match' => ['Nmap Scripting Engine'], 'category' => 'scanner', 'operator' => null],
    ['name' => 'sqlmap', 'match' => ['sqlmap'], 'category' => 'scanner', 'operator' => null],
    ['name' => 'Nikto', 'match' => ['Nikto'], 'category' => 'scanner', 'operator' => null],
    ['name' => 'WPScan', 'match' => ['WPScan'], 'category' => 'scanner', 'operator' => null],
    ['name' => 'masscan', 'match' => ['masscan'], 'category' => 'scanner', 'operator' => null],
    ['name' => 'LeakIX', 'match' => ['l9explore', 'l9tcpid', 'LeakIX'], 'category' => 'scanner', 'operator' => 'LeakIX'],
    ['name' => 'Odin', 'match' => ['odin.io'], 'category' => 'scanner', 'operator' => 'Odin'],
    ['name' => 'ModatScanner', 'match' => ['ModatScanner'], 'category' => 'scanner', 'operator' => 'Modat'],

    // Scripts and HTTP libraries
    ['name' => 'curl', 'match' => ['curl/'], 'category' => 'library', 'operator' => null],
    ['name' => 'Wget', 'match' => ['Wget/'], 'category' => 'library', 'operator' => null],
    ['name' => 'Python', 'match' => ['python-requests', 'python-urllib', 'Python-urllib', 'aiohttp', 'python-httpx', 'httpx/', 'Scrapy'], 'category' => 'library', 'operator' => null],
    ['name' => 'Go', 'match' => ['Go-http-client', 'colly'], 'category' => 'library', 'operator' => null],
    ['name' => 'Node.js', 'match' => ['node-fetch', 'axios/', 'undici', 'got (https://github.com/sindresorhus/got)', 'Node.js'], 'category' => 'library', 'operator' => null],
    ['name' => 'Java', 'match' => ['Java/', 'Apache-HttpClient', 'okhttp'], 'category' => 'library', 'operator' => null],
    ['name' => 'PHP', 'match' => ['GuzzleHttp', 'Symfony HttpClient', 'WordPress/'], 'category' => 'library', 'operator' => null],
    ['name' => 'Ruby', 'match' => ['Ruby', 'Faraday'], 'category' => 'library', 'operator' => null],
    ['name' => 'Perl', 'match' => ['libwww-perl'], 'category' => 'library', 'operator' => null],
    ['name' => '.NET', 'match' => ['WinHttp', 'RestSharp'], 'category' => 'library', 'operator' => null],
    ['name' => 'Feed readers', 'match' => ['Feedly', 'Inoreader', 'NewsBlur', 'Feedbin', 'FreshRSS', 'Tiny Tiny RSS', 'NetNewsWire'], 'category' => 'library', 'operator' => null],
];
