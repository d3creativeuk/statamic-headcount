# Changelog

All notable changes to `d3creative/statamic-bots-vs-people` are documented here.

This project follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). Releases are git-tag driven
(`composer.json` carries no `version` field).

## [1.0.0] - Unreleased

### Added

- **Tools → Utilities → Bots vs People.** The share of page requests from people, suspected
  bots and bots over 7, 30 or 90 days, per day and by type of traffic, with every bot by name,
  the pages AI crawlers read most and the pages people read most.
- **Two sources.** A middleware that records each front-end request after the response is sent
  (the default, no setup), or the web server's access log (`BOTS_VS_PEOPLE_SOURCE=log`), read
  incrementally every ten minutes and followed through logrotate.
- **A list of more than 100 bots**, sorted into search engines, AI crawlers, SEO tools, link
  previews, uptime monitors, testing tools, scripts and vulnerability scanners.
- **Fake bot detection.** Bots claiming to be from Google, Bing, Apple, OpenAI or Perplexity are
  checked against the IP ranges those operators publish, downloaded weekly.
- **Suspected bots.** Clients with a browser's user agent that don't send a browser's headers
  (middleware) or fetch the page's assets (access log) are counted apart from people.
- **Probe detection.** Requests for `.env`, `wp-login.php` and other files a Statamic site
  doesn't have count as vulnerability scanners.
- **Dashboard widget** (`bots_vs_people`), shown only to users who can see the utility.
- **Commands:** `bots-vs-people:report`, `:aggregate`, `:import` (including whole `.gz` files
  once), `:ranges` and `:prune`, scheduled automatically.
- **Privacy by design.** No IP addresses, cookies or query strings are stored. Visitors are a
  daily-salted hash, and the hashes are deleted once each day is finished.
