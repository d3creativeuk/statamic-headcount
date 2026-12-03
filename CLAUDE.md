# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Statamic addon (`d3creative/statamic-headcount`) that splits a site's traffic into people, suspected bots and named bots, and shows it in a Control Panel utility and dashboard widget. Distributed as a Composer package. Target: PHP 8.3+ and Statamic 6 only (Laravel 12.40+/13). Don't use Statamic 5 workarounds or PHP 8.4+ features.

## Data flow

1. **Source.** Either [RecordRequest](src/Http/Middleware/RecordRequest.php) (default, pushed to the `web` group, records in `terminate()`) appends one JSON line per request to `storage/app/headcount/buffer.jsonl` via [Buffer](src/Ingest/Buffer.php), or [LogImporter](src/Ingest/LogImporter.php) reads an access log (combined format, [LogParser](src/Ingest/LogParser.php)) incrementally, tracking inode and offset per path in `state.json`.
2. **Hit.** Both produce [Hit](src/Ingest/Hit.php) objects: time, method, path (no query string), status, user agent, visitor hash, `browserSignals` (middleware: had browser headers), `inRanges` (claimed verifiable bot inside its operator's ranges).
3. **Aggregator.** [Aggregator](src/Storage/Aggregator.php) classifies each hit with [Classifier](src/Classification/Classifier.php) in two passes per batch (pass 1 finds visitors with browser evidence, pass 2 counts) and updates one JSON file per day through [DayStore](src/Storage/DayStore.php).
4. **Report.** [Report](src/Reports/Report.php) adds up days for the views; [Status](src/Reports/Status.php) turns setup problems into notices.

Classification order lives in `Classifier::classify()`: catalogue ([resources/data/bots.php](resources/data/bots.php), first match wins, so order matters) → probe paths (config `probes`) → declared-bot words → browser UA (person if the visitor showed evidence that day, else suspect) → other.

## Invariants

- **Never store an IP address.** Visitors are `Visitor::hash()` (HMAC of IP + UA, keyed with app key + date). IPs are used in memory only, for the hash, exclusions and range checks. A test greps the stores for the IP.
- **Never store query strings.** `Paths::normalise()` drops them.
- **Recording must never break or slow a request.** `terminate()` swallows everything; the web path only appends a line. No HTTP calls and no aggregation on a front-end request. Range downloads happen only in `headcount:ranges` (console).
- **No telemetry.** The only outbound requests are the configured IP range lists. Don't add calls to D3 Creative.
- **Views render inside `v-pre` blocks with inline styles.** Statamic compiles utility/widget HTML as a Vue template, and paths and user agents come from visitors, so `{{ }}` in a bot's path must never be compiled. The one compiled control is the daily chart's `<ui-combobox>`: it prints no text, and its options go in as JSON in a bound attribute, which Vue treats as data. Anything that prints text stays in a `v-pre` block; `ControlPanelTest` strips those blocks and checks only containers, the chart's fixed heading and the combobox remain. Statamic 6 drops `<style>` tags from utility views, so hover effects and dark mode live in [resources/css/headcount.css](resources/css/headcount.css), published by `statamic:install`.
- **Every colour in a view is a `var(--headcount-*)`** from [View\Theme](src/View/Theme.php), set inline on the root (`data-headcount`) with its light value. The stylesheet overrides them under `.dark` with Statamic's `--theme-color-*` greys (`!important`, since the inline value would otherwise win). A new colour goes in `Theme::LIGHT` and the stylesheet's dark block; `ThemeTest` fails on a fixed colour in a view or a colour with no dark value.
- **JSON stores are written atomically** (`Storage::writeJson`, temp file + rename) and read-modify-write goes through `Storage::readJsonForWrite` (moves a corrupt file aside rather than overwriting it) under `Storage::withLock()`.
- **Catalogue tokens are case-insensitive substrings.** Check a new token can't appear in a real browser's UA (in-app browsers add "[Pinterest/iOS]", "Barcelona" for Threads; "ploi" is inside "exploit").
- **Schedule registration swallows exceptions**: it runs while artisan boots, so a throw would stop every command on the host.

## Commands

```bash
vendor/bin/phpunit           # tests (Statamic AddonTestCase, storage in a temp dir per test)
composer validate --strict
```

No build step: views are Blade with inline styles. To try it in a real site, path-repo it into a Statamic 6 project and `composer require d3creative/statamic-headcount:@dev`, then open `/cp/utilities/headcount`. Never commit the path repository to the host project.
