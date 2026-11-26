# Bots vs People by D3 Creative

**See how much of your Statamic site's traffic is real people and how much is bots, which bots they are, and which pages the AI crawlers read.**

Analytics tools like Google Analytics, Plausible and Fathom count visitors whose browser runs their JavaScript, and they filter out the bots they recognise. That makes them good at counting people. It also means they can't tell you how much of your traffic isn't people at all: search engines, AI crawlers, SEO tools, uptime monitors, link previews, scripts and vulnerability scanners.

Bots vs People counts every request on the server and sorts it:

- **People and bots, side by side.** The share of page requests from real people, suspected bots and named bots, per day and in total.
- **Every bot by name.** Googlebot, GPTBot, ClaudeBot, PerplexityBot, Meta's AI crawler, AhrefsBot, UptimeRobot and more than 100 others, grouped by type.
- **What the AI crawlers read.** The pages AI crawlers and assistants request most, which are the pages most likely to shape what AI tools say about you.
- **Fake bots caught.** Google, Bing, Apple, OpenAI and Perplexity publish the IP ranges their bots use. A "Googlebot" from anywhere else is counted as a fake.
- **Suspected bots.** Clients that send a browser's user agent but don't behave like a browser are counted separately from people.

Everything stays on your server. No IP addresses or cookies are stored. See [Privacy](#privacy).

## Requirements

- Statamic 6 and PHP 8.3+
- Laravel's scheduler running (`* * * * * php artisan schedule:run`), which most Statamic hosts already have

## Installation

```bash
composer require d3creative/statamic-bots-vs-people
```

That's all for the default setup. Requests are recorded from the next page load, counted every five minutes by the scheduler, and shown under **Tools → Utilities → Bots vs People** in the Control Panel.

Super admins see the utility straight away. To give a role access, tick **Bots vs People** under Utilities in the role's permissions.

To change any setting, publish the config file:

```bash
php artisan vendor:publish --tag=bots-vs-people-config
```

### Dashboard widget

Add the widget to `config/statamic/cp.php`:

```php
'widgets' => [
    ['type' => 'bots_vs_people', 'width' => 50],
],
```

It shows the last 7 days. Add `'days' => 30` to change that. It only appears for users who can see the utility.

## Choosing where requests come from

There are two sources. The default works everywhere. The access log is more complete if you can give PHP access to it.

| | Middleware (default) | Access log |
|---|---|---|
| Setup | None | Point it at your NGINX or Apache log |
| Works on shared hosting | Yes | Only if PHP can read the log |
| Sees pages served by Statamic | Yes, including the "half" static cache | Yes |
| Sees pages served by the "full" static cache | No | Yes |
| Sees CSS, JavaScript and images | No | Yes |
| Sees requests your web server blocks | No | Yes |
| How it spots a real browser | The headers every current browser sends | The browser fetching the page's CSS, JavaScript and images |

### Middleware

Bots vs People adds a middleware to Laravel's `web` group. It records each request after the response has been sent, so pages don't wait for it, and appends one line to a buffer file. The scheduler counts the buffer every five minutes, and opening the utility counts what's waiting (up to 2MB, the rest is left to the scheduler) so the report is current. If the scheduler stops, recording pauses at 20MB rather than filling the disk, and the utility tells you.

If your site uses Statamic's **full** static caching, your web server answers most pages without running PHP, so the middleware can't see them. The utility warns you about this. Use the access log instead.

### Access log

Set the source and the path to your site's access log in `.env`:

```env
BOTS_VS_PEOPLE_SOURCE=log
BOTS_VS_PEOPLE_LOG_PATHS=/var/log/nginx/example.com/access.log
```

Separate several logs with commas. The log must use the standard `combined` format, which NGINX and Apache both write by default (NGINX's `main` format works too).

The scheduler reads new lines every ten minutes and remembers where it stopped. When logrotate moves the log aside, it finishes the old file (`access.log.1`) before starting the new one.

**PHP needs to be able to read the log.** On most servers the log belongs to root and the `adm` group, and PHP runs as another user (`ploi`, `forge` or `www-data`), so it can't. Avoid adding the PHP user to `adm`: that group can also read your server's authentication logs. Instead, give the site its own log that the PHP user's group can read. For NGINX, in your site's `server` block:

```nginx
access_log /var/log/nginx/example.com/access.log combined;
```

Then create the folder, and a logrotate rule that recreates the file with that group (replace `ploi` with your PHP user, and `nginx` with `www-data` on Debian's own NGINX package):

```bash
sudo mkdir -p /var/log/nginx/example.com
sudo chgrp ploi /var/log/nginx/example.com
sudo chmod 750 /var/log/nginx/example.com
```

```
# /etc/logrotate.d/example.com
/var/log/nginx/example.com/*.log {
    daily
    rotate 30
    compress
    delaycompress
    missingok
    notifempty
    create 0640 nginx ploi
    sharedscripts
    postrotate
        [ -f /run/nginx.pid ] && kill -USR1 `cat /run/nginx.pid`
    endscript
}
```

Reload NGINX (`sudo nginx -t && sudo systemctl reload nginx`). If PHP can't read the log, the utility tells you so.

If you'd rather not change permissions at all, a root cron job can copy the log somewhere PHP can read once a day, and you can import each copy with the `bots-vs-people:import` command below.

#### Importing older logs

To include logs from before you installed the addon, pass them to the import command. `.gz` files are read directly. Each file is remembered, so importing it twice doesn't double the figures.

```bash
php artisan bots-vs-people:import /var/log/nginx/example.com/access.log.2.gz /var/log/nginx/example.com/access.log.3.gz
```

Don't import files the scheduler has read or will read. The current log and `access.log.1` are read automatically.

## How traffic is sorted

Each request is checked in this order:

1. **A bot Bots vs People knows.** Matched on the user agent against a list of more than 100 bots. If its operator publishes IP ranges and the request came from outside them, it's a fake.
2. **A probe.** Requests for files a Statamic site doesn't have, such as `/.env`, `/wp-login.php` or `/phpmyadmin`, are vulnerability scanners, whatever they claim to be.
3. **A bot it doesn't know.** A user agent that says it's a bot ("bot", "crawler", a URL) is listed by the name it gives.
4. **A browser.** A browser's user agent counts as a person once that visitor has shown a real browser's signs that day. Otherwise it's a suspected bot.
5. **Anything else** is counted with other bots.

| Type | What it covers |
|---|---|
| People | Real browsers that behaved like one |
| Suspected bots | Sent a browser's user agent but showed none of a browser's signs |
| Search engines | Googlebot, Bingbot, Applebot, DuckDuckBot, YandexBot and others |
| AI crawlers | GPTBot, ChatGPT-User, ClaudeBot, PerplexityBot, Meta's AI crawler, Amazonbot, Bytespider, CCBot and others |
| SEO tools | Ahrefs, Semrush, Majestic, Moz, Screaming Frog and others |
| Link previews | Fetched when someone shares a link on LinkedIn, X, Bluesky, Slack, WhatsApp and others |
| Uptime monitors | UptimeRobot, Pingdom, Oh Dear, Better Stack and others |
| Testing tools | Lighthouse, GTmetrix, validators and headless browsers |
| Scripts | curl, Python, Go and other HTTP libraries, or no user agent at all |
| Vulnerability scanners | Probes for files and admin pages, and scanners that name themselves |
| Fake bots | Claimed to be a verifiable bot from outside its published IP ranges |
| Other bots | Said they were a bot, but aren't on the list |

Shares are of **page requests**: everything except CSS, JavaScript, fonts, images and media. That's what most people mean by traffic.

### Checking bots are who they say they are

Once a week the scheduler downloads the IP range lists that Google, Bing, Apple, OpenAI (GPTBot, OAI-SearchBot and ChatGPT-User) and Perplexity publish. Requests are checked against the stored copy, so a slow download never holds up a page. The **Checked** column in the utility shows whether each bot was verified. Bots whose operators don't publish ranges, such as ClaudeBot, are named by user agent only.

To download the lists straight away, run `php artisan bots-vs-people:ranges`. To switch checking off, set `BOTS_VS_PEOPLE_VERIFY=false`.

## Commands

| Command | What it does |
|---|---|
| `bots-vs-people:report --days=7` | Shows the split and the top bots in the terminal |
| `bots-vs-people:aggregate` | Counts what the middleware has recorded (every five minutes by the scheduler) |
| `bots-vs-people:import` | Reads new lines from the configured logs (every ten minutes when the source is `log`) |
| `bots-vs-people:import <files>` | Imports whole log files once, such as older rotated logs |
| `bots-vs-people:ranges` | Downloads the published bot IP ranges (weekly) |
| `bots-vs-people:prune` | Deletes days older than the retention period (nightly) |

## Configuration

These cover most needs. The [config file](config/bots-vs-people.php) explains every option.

| `.env` setting | Default | |
|---|---|---|
| `BOTS_VS_PEOPLE_ENABLED` | `true` | `false` stops recording. The Control Panel still shows what was recorded |
| `BOTS_VS_PEOPLE_SOURCE` | `middleware` | `middleware` or `log` |
| `BOTS_VS_PEOPLE_LOG_PATHS` | | Comma-separated access log paths, for the `log` source |
| `BOTS_VS_PEOPLE_LOG_SCHEDULE` | `*/10 * * * *` | How often the logs are read |
| `BOTS_VS_PEOPLE_RETENTION_DAYS` | `90` | Days of totals to keep |
| `BOTS_VS_PEOPLE_EXCLUDE_IPS` | | Comma-separated IPs or ranges to leave out, such as your office |
| `BOTS_VS_PEOPLE_VERIFY` | `true` | Check bots against their operators' published IP ranges |
| `BOTS_VS_PEOPLE_BRANDING` | `true` | Show "by D3 Creative" in the utility's footer |

The Control Panel is always left out. In the config file you can also leave out paths and user agents, change the probe patterns, and change the limits.

## Privacy

- **No IP addresses are stored.** A visitor is a hash of IP address and user agent, keyed with your app key and the date. The same visitor gets a new, unrelated hash every day, so visits can't be linked across days. IP addresses are only used in memory, to make that hash and to check a claimed bot against its operator's ranges.
- **No cookies and no JavaScript.** Nothing is added to your pages.
- **No query strings.** Paths are stored without them, because they can hold email addresses or tokens.
- **Everything stays on your server**, under `storage/app/bots-vs-people`, as daily totals. The list of visitor hashes is deleted once each day is finished. Days older than the retention period (90 by default) are deleted.
- **The only outbound requests** are the weekly downloads of the IP range lists from Google, Bing, Apple, OpenAI and Perplexity. They send nothing about your site. Set `BOTS_VS_PEOPLE_VERIFY=false` to make none. Nothing is ever sent to D3 Creative.

If you use the access log source, your web server's own logs contain IP addresses anyway. Your privacy policy should already say how long you keep them.

## Limitations

The figures are a good estimate, not an exact count.

- **Bots that use a real browser** (headless Chrome with its user agent changed) fetch assets and send browser headers like a person, so they can count as people.
- **Suspected bots include some people.** A privacy browser or extension that strips headers, or a visitor who leaves before the page's CSS loads, can be counted as a suspected bot.
- **A CDN in front of your site**, such as Cloudflare with page caching, answers requests before they reach your server. Neither source sees those.
- **Visitors are counted per day**, like Plausible. The visitor figure in the utility is daily unique visitors added up, not unique visitors over the period.
- **Very busy sites.** Each day keeps the top 300 paths per type of traffic and up to 50,000 visitor hashes. Beyond those, counts are still added up but not broken down.

## Support

Bots vs People is maintained by [D3 Creative](https://d3creative.uk/?utm_source=bots-vs-people&utm_medium=readme&utm_campaign=support). Report bugs or ask questions in [GitHub issues](https://github.com/d3creativeuk/statamic-bots-vs-people/issues). Report security problems privately instead. See the [security policy](SECURITY.md). For managed Statamic maintenance, visit [d3creative.uk/services/statamic-maintenance](https://d3creative.uk/services/statamic-maintenance?utm_source=bots-vs-people&utm_medium=readme&utm_campaign=support).

## License

MIT. See [LICENSE](LICENSE).
