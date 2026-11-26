# Security Policy

## Reporting a vulnerability

If you believe you have found a security vulnerability in Bots vs People, please report it privately. **Do not open a public GitHub issue for security problems.**

Report it via **[d3creative.uk/contact](https://d3creative.uk/contact?utm_source=bots-vs-people&utm_medium=security-policy&utm_campaign=vulnerability-report)**.

Please include:

- A description of the issue and the impact you believe it has.
- Steps to reproduce (proof of concept, the request or log line involved, etc.).
- The Bots vs People version, Statamic version, PHP version, and host OS where you observed the issue.
- Any relevant logs, stack traces, or screenshots.

## What to expect

- Bots vs People is a free addon maintained on a best-effort basis, so I cannot commit to a fixed response time.
- I will keep you updated on progress while I investigate, validate, and prepare a fix.
- Once a fix is released, I will credit reporters in the release notes unless you ask to remain anonymous.
- There is no paid bug bounty.

## Scope

In scope:

- The addon source in this repository (PHP, Blade views, the bot list, Composer manifest).
- The middleware Bots vs People adds to Laravel's `web` group, which sees every front-end request, including requests crafted by bots and scanners.
- The Control Panel utility and dashboard widget, which display paths and user agents sent by visitors.
- The access log reader and the artisan commands `bots-vs-people:aggregate`, `bots-vs-people:import`, `bots-vs-people:ranges`, `bots-vs-people:prune` and `bots-vs-people:report`.
- The files it stores under `storage/app/bots-vs-people`, including any way to recover an IP address from them.

Bots vs People's permission model: the utility and widget are visible to super admins and to roles with the `access bots-vs-people utility` permission. A way round that is in scope.

Out of scope:

- Vulnerabilities in Statamic, Laravel, PHP, or third-party packages themselves. Report those upstream.
- The IP range lists published by Google, Bing, Apple, OpenAI and Perplexity. Report problems with those to the operator.
- Bots that avoid being classified as bots. Classification is a best estimate (see the README's Limitations); evading it isn't a vulnerability.
- Findings produced by automated scanners with no demonstrated exploit path.

## Supported versions

| Statamic | PHP  | Supported |
| -------- | ---- | --------- |
| 6.x      | 8.3+ | Yes       |
| 5.x      | -    | No        |
