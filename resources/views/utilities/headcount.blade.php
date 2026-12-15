{{--
    Headcount: the utility page (Tools > Utilities > Headcount).

    v-pre: Statamic compiles utility HTML as a Vue template, so Vue would run
    any {{ }} inside printed text. Paths and user agents come from visitors,
    so a bot requesting /{{ ...js... }} could otherwise run script in a CP
    session. v-pre stops Vue compiling a subtree. Keep all markup inside a
    v-pre block. The one exception is the daily chart's <ui-combobox>,
    Statamic's own searchable dropdown, which only works compiled: it prints
    no text of its own, and its options, bot names included, go in as JSON
    in a bound attribute, which Vue reads as data and shows with v-text.

    Inline styles only: Statamic 6 lifts this view's content out of the CP
    layout, which drops <style> tags, and the CP's own classes change between
    releases.
--}}
@php
    $r = $report;
    $t = $r['totals'];
    $n = fn ($value) => number_format((int) $value);
    $card = 'background:var(--headcount-card); color:var(--headcount-text); border:1px solid var(--headcount-card-border); border-radius:10px; padding:20px;';
    $h2 = 'font-size:16px; font-weight:600; color:var(--headcount-heading); margin:0 0 4px;';
    $muted = 'color:var(--headcount-muted); font-size:13px; line-height:1.5;';
    // Outside the cards the CP's own background shows through (light or dark
    // mode), so inherit its text colour instead of fixing one.
    $outside = 'color:inherit; opacity:.8; font-size:13px; line-height:1.5;';
    $th = 'text-align:left; font-weight:600; font-size:12px; color:var(--headcount-muted); padding:8px 10px; border-bottom:1px solid var(--headcount-border); white-space:nowrap;';
    $td = 'padding:8px 10px; border-bottom:1px solid var(--headcount-line); font-size:13px; vertical-align:top;';
    $num = $td . ' text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap;';
    // Every colour is a custom property, set on the root below from
    // View\Theme, so a colourway can be tried by editing values on that
    // element, and the stylesheet can swap them for dark mode.
    $palette = \D3Creative\Headcount\View\Theme::variables();
    $colours = ['people' => 'var(--headcount-humans)', 'suspect' => 'var(--headcount-suspected)', 'bots' => 'var(--headcount-bots)'];
    $labels = ['people' => 'Humans', 'suspect' => 'Suspected bots', 'bots' => 'Bots'];
    $show = $show ?? 'all';
    $tab = $tab ?? 'overview';
    // The daily chart's "Show as a table" link, switched off for now. The
    // table is still printed, hidden from sight, because the chart itself is
    // aria-hidden and this is what a screen reader gets instead. Set to true
    // to bring the link back.
    $showChartTable = false;
    $srOnly = 'position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0 0 0 0); white-space:nowrap; border:0;';
    // Each link keeps the other settings: changing the period keeps the
    // chart's filter and the open tab, and so on. Encoded, since a bot's name
    // (show=bot:...) can hold any character.
    $url = fn ($days, $type = null, $open = null) => cp_route('utilities.headcount') . '?' . http_build_query(
        ['days' => $days]
        + (($type ?? $show) !== 'all' ? ['show' => $type ?? $show] : [])
        + (($open ?? $tab) !== 'overview' ? ['tab' => $open ?? $tab] : [])
    );
    // "1 human", "2 humans" for the hover titles.
    $count = fn ($value, $singular) => $n($value) . ' ' . \Illuminate\Support\Str::plural($singular, (int) $value);
    $singular = ['people' => 'human', 'suspect' => 'suspected bot', 'bots' => 'bot'];
    $pct = fn ($part, $whole) => $whole > 0 ? round($part / $whole * 100, 1) : 0;
    $tip = \D3Creative\Headcount\View\Tooltip::attributes(...);
@endphp

@extends('statamic::layout')

@section('title', 'Headcount')

@section('content')
<div data-headcount style="{{ $palette }} display:flex; flex-direction:column; gap:20px; padding-bottom:40px;">
<div v-pre style="display:contents;">

    <header style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:16px; padding:32px 0 0;">
        <div>
            <h1 style="font-size:25px; line-height:1.25; font-weight:500; color:inherit; margin:0;">
                Headcount <span style="font-weight:400; opacity:.7;">Bots vs Humans</span>
            </h1>
            <p style="{{ $outside }} margin:4px 0 0;">
                {{ $r['start'] === $r['end'] ? 'Today' : \Carbon\Carbon::parse($r['start'])->format('j M') . ' to ' . \Carbon\Carbon::parse($r['end'])->format('j M Y') }}
                · {{ $status['source'] === 'log' ? 'from your web server\'s access log' : 'recorded as pages are served' }}
            </p>
        </div>

        <nav aria-label="Period">
            <ul style="display:flex; gap:4px; list-style:none; margin:0; padding:4px; background:var(--headcount-fill); border-radius:8px;">
                @foreach ($periods as $period)
                    @php $current = $period === $r['days']; @endphp
                    <li>
                        <a href="{{ $url($period) }}"
                           @if ($current) aria-current="page" @endif
                           style="display:block; padding:6px 12px; border-radius:6px; font-size:13px; font-weight:500; text-decoration:none; {{ $current ? 'background:var(--headcount-raised); color:var(--headcount-heading); box-shadow:var(--headcount-raised-shadow);' : 'color:var(--headcount-label);' }}">
                            {{ $period }} days
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    </header>

    @foreach ($status['notices'] as $notice)
        @php
            $tone = match ($notice['level']) {
                'error' => 'background:var(--headcount-error-bg); border-color:var(--headcount-error-border); color:var(--headcount-error-text);',
                'warning' => 'background:var(--headcount-warning-bg); border-color:var(--headcount-warning-border); color:var(--headcount-warning-text);',
                default => 'background:var(--headcount-info-bg); border-color:var(--headcount-info-border); color:var(--headcount-info-text);',
            };
        @endphp
        <div role="{{ $notice['level'] === 'error' ? 'alert' : 'status' }}" style="border:1px solid; border-radius:8px; padding:12px 14px; font-size:13px; line-height:1.5; {{ $tone }}">
            {{ $notice['text'] }}
        </div>
    @endforeach

    @if (! $r['has_data'])
        <section style="{{ $card }}" aria-labelledby="hc-empty">
            <h2 id="hc-empty" style="{{ $h2 }}">Nothing recorded yet</h2>
            @if ($status['source'] === 'log')
                <p style="{{ $muted }} margin:8px 0 0;">
                    Headcount reads your access log every ten minutes. To read it now, run
                    <code style="background:var(--headcount-fill); padding:1px 5px; border-radius:4px;">php artisan headcount:import</code>.
                    To include older logs, pass them to the same command, e.g.
                    <code style="background:var(--headcount-fill); padding:1px 5px; border-radius:4px;">php artisan headcount:import /var/log/nginx/access.log.2.gz</code>.
                </p>
            @else
                <p style="{{ $muted }} margin:8px 0 0;">
                    Requests are recorded as your site serves them and counted every five minutes by Laravel's scheduler.
                    Visit a page on the site, then reload this one. If nothing appears, check
                    <code style="background:var(--headcount-fill); padding:1px 5px; border-radius:4px;">php artisan schedule:run</code>
                    runs every minute on the server.
                </p>
            @endif
        </section>
    @else
        </div>{{-- Closes the v-pre block: the tabs, and the chart in the first, are compiled. --}}

        {{-- Tabs, Statamic's own, at the top so the first view is short and
             the other tabs are in sight. Compiled like the combobox: whatever
             prints text in the open tab sits in a v-pre block, and only the
             open tab is rendered. Switching reloads the report through Inertia
             with ?tab=, which every other link keeps, so a tab can be linked
             to and stays open when the period or the chart's filter changes. --}}
        <ui-tabs
            model-value="{{ $tab }}"
            v-on:update:model-value="(name) => name ? $inertia.visit({{ json_encode($url($r['days'], null, '__TAB__')) }}.replace('__TAB__', encodeURIComponent(name)), { preserveScroll: true }) : null"
        >
            <ui-tab-list>
                <ui-tab-trigger name="overview" text="Overview"></ui-tab-trigger>
                <ui-tab-trigger name="traffic" text="Traffic"></ui-tab-trigger>
                <ui-tab-trigger name="pages" text="Top pages"></ui-tab-trigger>
                <ui-tab-trigger name="bots" text="Bots"></ui-tab-trigger>
                <ui-tab-trigger name="missing" text="Missing pages"></ui-tab-trigger>
            </ui-tab-list>

            <ui-tab-content name="{{ $tab }}">
            <div style="display:flex; flex-direction:column; gap:20px; padding-top:20px;">
            @if ($tab === 'overview')
            <div v-pre style="display:contents;">
        {{-- Headline split --}}
        <section style="{{ $card }}" aria-labelledby="hc-split">
            <h2 id="hc-split" style="{{ $h2 }}">Who requested your pages</h2>
            <p style="{{ $muted }} margin:0 0 16px;">
                {{ $n($t['pages']) }} page requests
                ({{ $n($t['requests']) }} including CSS, JavaScript and images).
            </p>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:16px; margin-bottom:16px;">
                @foreach ([
                    ['key' => 'people', 'label' => 'Humans', 'share' => $t['people_share'], 'count' => $t['people'], 'note' => $n($r['visitors']['people']) . ' daily visitors, added up'],
                    ['key' => 'suspect', 'label' => 'Suspected bots', 'share' => $t['suspect_share'], 'count' => $t['suspect'], 'note' => 'Looked like a browser, didn\'t act like one'],
                    ['key' => 'bots', 'label' => 'Bots', 'share' => $t['bots_share'], 'count' => $t['bots'], 'note' => count($r['bots']) . ' named bots and tools'],
                ] as $stat)
                    <div style="border-left:4px solid {{ $colours[$stat['key']] }}; padding-left:12px;">
                        <div style="font-size:13px; color:var(--headcount-label); font-weight:500;">{{ $stat['label'] }}</div>
                        <div style="font-size:28px; font-weight:600; color:var(--headcount-heading); line-height:1.2; font-variant-numeric:tabular-nums;">{{ $stat['share'] }}%</div>
                        <div style="{{ $muted }}">{{ $n($stat['count']) }} page requests · {{ $stat['note'] }}</div>
                    </div>
                @endforeach
            </div>

            {{-- The end segments are rounded rather than the bar clipped with
                 overflow:hidden, which would clip the hover tips too. --}}
            @php
                $segments = array_filter(['people' => $t['people_share'], 'suspect' => $t['suspect_share'], 'bots' => $t['bots_share']], fn ($share) => $share > 0);
                $before = 0;
            @endphp
            <div aria-hidden="true" style="display:flex; gap:2px; height:14px;">
                @foreach ($segments as $key => $share)
                    <div {{ $tip($labels[$key] . ': ' . $count($t[$key], 'page request') . ' (' . $share . '%)', ($before + $share / 2) / 100) }}
                         style="width:{{ $share }}%; background:{{ $colours[$key] }};{{ $loop->first ? ' border-top-left-radius:7px; border-bottom-left-radius:7px;' : '' }}{{ $loop->last ? ' border-top-right-radius:7px; border-bottom-right-radius:7px;' : '' }}"></div>
                    @php $before += $share; @endphp
                @endforeach
            </div>
        </section>
            </div>

        {{-- Daily chart. Compiled for the combobox, so everything that
             prints text sits in a v-pre block of its own. --}}
        <section style="{{ $card }}" aria-labelledby="hc-daily">
            <h2 id="hc-daily" style="{{ $h2 }}">Page requests per day</h2>
            {{-- The legend doubles as the quick filter, and the combobox
                 reaches every type of bot and every bot by name. --}}
            <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px 16px; margin:0 0 12px;">
                <nav v-pre aria-label="Type of traffic">
                    <ul style="display:flex; flex-wrap:wrap; gap:4px; list-style:none; margin:0; padding:0;">
                        @php
                            $chips = ['all' => 'All'] + $labels;
                            // A type of bot or a bot picked in the search box gets a chip of its own.
                            if (! isset($chips[$show])) {
                                $chips[$show] = $filter['label'];
                            }
                        @endphp
                        @foreach ($chips as $type => $label)
                            @php $current = $type === $show; @endphp
                            <li>
                                @if ($type !== 'all' && ! isset($labels[$type]))
                                {{-- Picked in the search box: always the current one,
                                     so it's a label with a cross to go back to all
                                     traffic, rather than a link to itself. --}}
                                <span style="display:inline-flex; align-items:center; gap:6px; padding:4px 4px 4px 10px; border-radius:6px; font-size:13px; background:var(--headcount-fill); color:var(--headcount-heading); font-weight:600;">
                                    <span aria-hidden="true" style="display:inline-block; width:10px; height:10px; background:{{ $colours[$filter['bucket']] }}; border-radius:2px;"></span>
                                    <span aria-current="true">{{ $label }}</span>
                                    <a href="{{ $url($r['days'], 'all') }}#hc-daily" data-headcount-clear
                                       aria-label="Remove the {{ $label }} filter" title="Remove filter"
                                       style="display:inline-flex; align-items:center; justify-content:center; width:18px; height:18px; border-radius:4px; color:var(--headcount-faint);">
                                        <svg aria-hidden="true" width="10" height="10" viewBox="0 0 10 10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M2 2l6 6M8 2l-6 6"/></svg>
                                    </a>
                                </span>
                                @else
                                <a href="{{ $url($r['days'], $type) }}#hc-daily"
                                   @if ($current) aria-current="true" @endif
                                   style="display:inline-flex; align-items:center; gap:6px; padding:4px 10px; border-radius:6px; font-size:13px; text-decoration:none; {{ $current ? 'background:var(--headcount-fill); color:var(--headcount-heading); font-weight:600;' : 'color:var(--headcount-muted);' }}">
                                    @if ($type === 'all')
                                        <span aria-hidden="true" style="display:inline-flex; gap:1px;">
                                            @foreach (array_keys($labels) as $key)
                                                <span style="display:inline-block; width:4px; height:10px; background:{{ $colours[$key] }}; border-radius:1px;"></span>
                                            @endforeach
                                        </span>
                                    @else
                                        <span aria-hidden="true" style="display:inline-block; width:10px; height:10px; background:{{ $colours[isset($labels[$type]) ? $type : $filter['bucket']] }}; border-radius:2px;"></span>
                                    @endif
                                    {{ $label }}
                                </a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </nav>

                {{-- Picking an option reloads the report through Inertia, as the
                     CP's own pages do, keeping the scroll position. The URL is
                     built here with a placeholder for the option's key. --}}
                <div style="width:280px; max-width:100%;">
                    <ui-combobox
                        size="sm"
                        placeholder="Search types and bots"
                        aria-label="Show one type of traffic or bot"
                        model-value="{{ $show }}"
                        v-bind:options="{{ json_encode($filterOptions) }}"
                        v-on:update:model-value="(key) => key ? $inertia.visit({{ json_encode($url($r['days'], '__SHOW__')) }}.replace('__SHOW__', encodeURIComponent(key)), { preserveScroll: true }) : null"
                    >
                        {{-- Each type of bot reads as a heading, still selectable,
                             with its bots indented under it. v-text, so the label
                             is set as plain text. truncate, as Statamic's own rows
                             have: each row is a button, which would centre and wrap
                             a long name, and the list expects rows one line high. --}}
                        <template v-slot:option="option">
                            <span v-if="option.kind === 'bot'" class="truncate" style="padding-inline-start:14px;" v-text="option.label"></span>
                            <span v-else-if="option.kind === 'type'" class="truncate" style="font-weight:600;" v-text="option.label"></span>
                            <span v-else class="truncate" v-text="option.label"></span>
                        </template>
                    </ui-combobox>
                </div>
            </div>

            <div v-pre>

            @php
                $stacked = $filter['kind'] === 'all';
                // One segment per type when everything's shown, else one for
                // what's picked, scaled so it fills the chart rather than
                // sitting under the height of all three.
                $segmentsFor = function (array $point) use ($stacked, $filter, $labels) {
                    if ($stacked) {
                        return array_map(fn ($key) => ['key' => $key, 'value' => $point[$key]], array_keys($labels));
                    }

                    return [['key' => $filter['bucket'], 'value' => \D3Creative\Headcount\Reports\ChartFilter::value($point, $filter)]];
                };
                $max = max(1, ...array_map(fn ($p) => array_sum(array_column($segmentsFor($p), 'value')), $r['series']));
                $shownTotal = array_sum(array_map(fn ($p) => array_sum(array_column($segmentsFor($p), 'value')), $r['series']));
                // "from AI crawlers", "from search engines", "from GPTBot".
                $from = $filter['kind'] === 'category' && ! ctype_upper(substr($filter['label'], 1, 1)) ? lcfirst($filter['label']) : $filter['label'];
            @endphp

            @if ($filter['unmatched'] !== null)
                <p role="status" style="{{ $muted }} margin:0 0 12px;">Nothing matches “{{ $filter['unmatched'] }}”. Pick a type of traffic or a bot from the list.</p>
            @elseif (! $stacked && $shownTotal === 0)
                <p role="status" style="{{ $muted }} margin:0 0 12px;">No page requests from {{ $from }} in these {{ $r['days'] }} days.</p>
            @endif

            <div aria-hidden="true" style="display:flex; align-items:flex-end; gap:{{ $r['days'] > 30 ? 1 : 3 }}px; height:160px; border-bottom:1px solid var(--headcount-axis);">
                @foreach ($r['series'] as $point)
                    @php
                        $day = \Carbon\Carbon::parse($point['date'])->format('D j M');
                        $total = $point['people'] + $point['suspect'] + $point['bots'];
                        $segments = $segmentsFor($point);
                        $shown = array_sum(array_column($segments, 'value'));
                        $at = ($loop->index + 0.5) / count($r['series']);
                    @endphp
                    <div style="flex:1; min-width:2px; display:flex; flex-direction:column-reverse; height:{{ round($shown / $max * 100, 2) }}%;">
                        {{-- A tip on each segment, so hovering one shows its own numbers. --}}
                        @foreach ($segments as $segment)
                            @if ($segment['value'] > 0)
                                @php
                                    $what = $filter['kind'] === 'category' || $filter['kind'] === 'bot'
                                        ? $count($segment['value'], 'page request') . ' from ' . $from
                                        : $count($segment['value'], $singular[$segment['key']]);
                                @endphp
                                <div {{ $tip($day . ': ' . $what . ' (' . $pct($segment['value'], $total) . '% of ' . $count($total, 'page request') . ')', $at) }}
                                     style="flex:{{ $segment['value'] }} 0 0; background:{{ $colours[$segment['key']] }};"></div>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
            <div aria-hidden="true" style="display:flex; justify-content:space-between; {{ $muted }} margin-top:4px;">
                <span>{{ \Carbon\Carbon::parse($r['start'])->format('j M') }}</span>
                <span>{{ \Carbon\Carbon::parse($r['end'])->format('j M') }}</span>
            </div>

            @php
                // The table's extra column for a type of bot or a bot by name.
                $extra = in_array($filter['kind'], ['category', 'bot'], true);
            @endphp
            @if ($showChartTable)
            <details style="margin-top:12px;">
                <summary style="cursor:pointer; font-size:13px; color:var(--headcount-link);">Show as a table</summary>
            @else
            <div style="{{ $srOnly }}">
            @endif
                <div style="overflow-x:auto; margin-top:8px;">
                    <table style="width:100%; border-collapse:collapse;">
                        <caption style="text-align:left; {{ $muted }} padding-bottom:6px;">Page requests per day</caption>
                        <thead>
                            <tr>
                                <th scope="col" style="{{ $th }}">Day</th>
                                <th scope="col" style="{{ $th }} text-align:right;">Humans</th>
                                <th scope="col" style="{{ $th }} text-align:right;">Suspected bots</th>
                                <th scope="col" style="{{ $th }} text-align:right;">Bots</th>
                                @if ($extra)
                                    <th scope="col" style="{{ $th }} text-align:right;">{{ $filter['label'] }}</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (array_reverse($r['series']) as $point)
                                <tr>
                                    <th scope="row" style="{{ $td }} font-weight:400; text-align:left;">{{ \Carbon\Carbon::parse($point['date'])->format('D j M Y') }}</th>
                                    <td style="{{ $num }}">{{ $n($point['people']) }}</td>
                                    <td style="{{ $num }}">{{ $n($point['suspect']) }}</td>
                                    <td style="{{ $num }}">{{ $n($point['bots']) }}</td>
                                    @if ($extra)
                                        <td style="{{ $num }}">{{ $n(\D3Creative\Headcount\Reports\ChartFilter::value($point, $filter)) }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @if ($showChartTable)
            </details>
            @else
            </div>
            @endif
            </div>
        </section>

            @elseif ($tab === 'traffic')
            <div v-pre style="display:contents;">
            {{-- Breakdown by type --}}
            <section style="{{ $card }}" aria-labelledby="hc-types">
                <h2 id="hc-types" style="{{ $h2 }}">By type of traffic</h2>
                <p style="{{ $muted }} margin:0 0 12px;">Share is of page requests. All requests also counts CSS, JavaScript and images.</p>

                <div style="overflow-x:auto;">
                    <table style="width:100%; border-collapse:collapse;">
                        <thead>
                            <tr>
                                <th scope="col" style="{{ $th }}">Type</th>
                                <th scope="col" style="{{ $th }} text-align:right;">Page requests</th>
                                <th scope="col" style="{{ $th }} text-align:right;">All requests</th>
                                <th scope="col" style="{{ $th }} width:30%;">Share</th>
                                <th scope="col" style="{{ $th }}">Most requested</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($r['categories'] as $row)
                                @php $bucket = $row['key'] === 'people' ? 'people' : ($row['key'] === 'suspect' ? 'suspect' : 'bots'); @endphp
                                <tr>
                                    <th scope="row" style="{{ $td }} text-align:left; font-weight:400;">
                                        <span style="font-weight:600; color:var(--headcount-heading);">{{ $row['label'] }}</span>
                                        <span style="display:block; {{ $muted }} font-size:12px; max-width:320px;">{{ $row['help'] }}</span>
                                    </th>
                                    <td style="{{ $num }}">{{ $n($row['pages']) }}</td>
                                    <td style="{{ $num }}">{{ $n($row['requests']) }}</td>
                                    <td style="{{ $td }}">
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <div aria-hidden="true" style="flex:1; height:8px; background:var(--headcount-fill); border-radius:4px; overflow:hidden; min-width:60px;">
                                                <div style="width:{{ $row['share'] }}%; height:100%; background:{{ $colours[$bucket] }};"></div>
                                            </div>
                                            <span style="font-variant-numeric:tabular-nums; min-width:44px; text-align:right;">{{ $row['share'] }}%</span>
                                        </div>
                                    </td>
                                    <td style="{{ $td }} {{ $muted }} font-size:12px;">
                                        @foreach (array_slice($row['top_paths'], 0, 3) as $path)
                                            <div style="overflow-wrap:anywhere;">{{ $path['path'] !== '' ? $path['path'] : 'Other paths' }} <span style="color:var(--headcount-faint);">({{ $n($path['count']) }})</span></div>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            </div>
            @elseif ($tab === 'pages')
            <div v-pre style="display:contents;">
            {{-- What AI crawlers and people read --}}
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:20px;">
                @foreach ([
                    ['id' => 'hc-ai', 'title' => 'What AI crawlers read', 'intro' => 'The pages AI crawlers and assistants requested most. These are the pages most likely to shape what AI tools say about you.', 'paths' => $r['ai_paths'], 'empty' => 'No AI crawlers in this period.'],
                    ['id' => 'hc-people', 'title' => 'What humans read', 'intro' => 'The pages real visitors requested most.', 'paths' => $r['people_paths'], 'empty' => 'No humans recorded in this period.'],
                ] as $list)
                    <section style="{{ $card }}" aria-labelledby="{{ $list['id'] }}">
                        <h2 id="{{ $list['id'] }}" style="{{ $h2 }}">{{ $list['title'] }}</h2>
                        <p style="{{ $muted }} margin:0 0 12px;">{{ $list['intro'] }}</p>

                        @if ($list['paths'] === [])
                            <p style="{{ $muted }}">{{ $list['empty'] }}</p>
                        @else
                            <ol style="list-style:none; margin:0; padding:0;">
                                @foreach ($list['paths'] as $path)
                                    <li style="display:flex; justify-content:space-between; gap:12px; padding:6px 0; border-bottom:1px solid var(--headcount-line); font-size:13px;">
                                        <span style="overflow-wrap:anywhere;">{{ $path['path'] !== '' ? $path['path'] : 'Other paths' }}</span>
                                        <span style="font-variant-numeric:tabular-nums; color:var(--headcount-label); white-space:nowrap;">{{ $n($path['count']) }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        @endif

                        @if ($list['id'] === 'hc-ai' && $r['ai_bots'] !== [])
                            <p style="{{ $muted }} margin:12px 0 0;">
                                From {{ implode(', ', array_map(fn ($bot) => $bot['name'] . ' (' . $n($bot['p']) . ')', array_slice($r['ai_bots'], 0, 6))) }}.
                            </p>
                        @endif
                    </section>
                @endforeach
            </div>
            </div>
            @elseif ($tab === 'bots')
            <div v-pre style="display:contents;">
            {{-- Bots --}}
            <section style="{{ $card }}" aria-labelledby="hc-bots">
                <h2 id="hc-bots" style="{{ $h2 }}">Bots by name</h2>
                <p style="{{ $muted }} margin:0 0 12px;">
                    @if ($status['verify'])
                        Verified means the requests came from the IP ranges the bot's operator publishes. A request claiming to be one of those bots from anywhere else is listed as fake.
                    @else
                        Bot verification is switched off, so bots are named by the user agent they send.
                    @endif
                </p>

                @if ($r['bots'] === [])
                    <p style="{{ $muted }}">No bots recorded in this period.</p>
                @else
                    <div style="overflow-x:auto;">
                        <table style="width:100%; border-collapse:collapse;">
                            <thead>
                                <tr>
                                    <th scope="col" style="{{ $th }}">Bot</th>
                                    <th scope="col" style="{{ $th }}">Type</th>
                                    <th scope="col" style="{{ $th }} text-align:right;">Page requests</th>
                                    <th scope="col" style="{{ $th }} text-align:right;">All requests</th>
                                    <th scope="col" style="{{ $th }}">Checked</th>
                                    <th scope="col" style="{{ $th }}">Most requested</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($r['bots'] as $bot)
                                    <tr>
                                        <th scope="row" style="{{ $td }} text-align:left; font-weight:400;">
                                            <span style="font-weight:600; color:var(--headcount-heading); overflow-wrap:anywhere;">{{ $bot['name'] }}</span>
                                            @if ($bot['operator'])
                                                <span style="display:block; {{ $muted }} font-size:12px;">{{ $bot['operator'] }}</span>
                                            @endif
                                        </th>
                                        <td style="{{ $td }}">{{ $bot['label'] }}</td>
                                        <td style="{{ $num }}">{{ $n($bot['p']) }}</td>
                                        <td style="{{ $num }}">{{ $n($bot['r']) }}</td>
                                        <td style="{{ $td }} white-space:nowrap;">
                                            @switch ($bot['verification'])
                                                @case ('verified')
                                                    <span style="color:var(--headcount-verified); font-weight:500;">✓ Verified</span>
                                                    @break
                                                @case ('mixed')
                                                    <span style="color:var(--headcount-label);">Partly verified</span>
                                                    @break
                                                @case ('unverified')
                                                    <span style="color:var(--headcount-label);">Not verified yet</span>
                                                    @break
                                                @case ('fake')
                                                    <span style="color:var(--headcount-fake); font-weight:500;">✕ Fake</span>
                                                    @break
                                                @default
                                                    <span style="color:var(--headcount-faint);">By user agent</span>
                                            @endswitch
                                        </td>
                                        <td style="{{ $td }} {{ $muted }} font-size:12px;">
                                            @foreach ($bot['top_paths'] as $path)
                                                <div style="overflow-wrap:anywhere;">{{ $path['path'] !== '' ? $path['path'] : 'Other paths' }} <span style="color:var(--headcount-faint);">({{ $n($path['count']) }})</span></div>
                                            @endforeach
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
            </div>
            @else
            <div v-pre style="display:contents;">
            {{-- Missing pages and suggested NGINX rules --}}
            @if (empty($missing['paths']))
                <section style="{{ $card }}" aria-labelledby="hc-missing">
                    <h2 id="hc-missing" style="{{ $h2 }}">Missing pages bots asked for</h2>
                    <p style="{{ $muted }} margin:0;">
                        @if ($missing === null)
                            This list couldn't be worked out. The error is in your Laravel log.
                        @else
                            No bot has asked for a missing page in these {{ $r['days'] }} days.
                        @endif
                    </p>
                </section>
            @else
                <section style="{{ $card }}" aria-labelledby="hc-missing">
                    <h2 id="hc-missing" style="{{ $h2 }}">Missing pages bots asked for</h2>
                    <p style="{{ $muted }} margin:0 0 12px;">
                        Paths that returned "not found" to bots and scanners. Requests your web server already blocks never reach Headcount,
                        so every one of these still cost your site a PHP request. Blocking them in NGINX stops that.
                    </p>

                    @php
                        // The rules first, since they're what to act on, then
                        // what each one blocks; paths without a rule are tucked
                        // away below with the reason.
                        $blocked = array_values(array_filter($missing['paths'], fn ($row) => $row['rule'] !== null));
                        $notBlocked = array_values(array_filter($missing['paths'], fn ($row) => $row['rule'] === null));
                        $h3 = 'font-size:14px; font-weight:600; color:var(--headcount-heading); margin:0 0 4px;';
                    @endphp

                    @if ($missing['rules'])
                        <h3 style="{{ $h3 }}">Suggested NGINX rules</h3>
                        <p style="{{ $muted }} margin:0 0 8px;">
                            Review these, then add them to this site's NGINX config and reload NGINX.
                            Each rule blocks a whole path, so check none could become a real page; paths under a real section of your site are never suggested.
                            Click the rules to select them all.
                            <code style="background:var(--headcount-fill); padding:1px 5px; border-radius:4px;">php artisan headcount:nginx-rules</code> prints the same in the terminal.
                        </p>
                        <pre style="user-select:all; background:var(--headcount-code-block); color:var(--headcount-code-text); padding:14px 16px; border-radius:8px; font-size:12px; line-height:1.6; overflow-x:auto; margin:0 0 20px; white-space:pre;">{{ $missing['rules'] }}</pre>
                    @elseif (! $missing['checked'])
                        <p style="{{ $muted }} margin:0 0 16px;">
                            No rules are suggested: this site's entries, terms or files couldn't be loaded to check them against, so a rule could block a real page.
                            The error is in your Laravel log.
                        </p>
                    @else
                        <p style="{{ $muted }} margin:0 0 16px;">Nothing has been requested often enough yet to suggest a rule.</p>
                    @endif

                    @foreach ([
                        ['rows' => $blocked, 'title' => 'What these rules block', 'column' => 'Blocked by', 'open' => true],
                        ['rows' => $notBlocked, 'title' => 'Not blocked (' . count($notBlocked) . ')', 'column' => 'Why not', 'open' => $blocked === []],
                    ] as $group)
                        @continue ($group['rows'] === [])
                        @php $rule = $group['column'] === 'Blocked by'; @endphp
                        <details @if ($group['open']) open @endif style="margin-top:{{ $loop->first ? 0 : 16 }}px;">
                            <summary style="cursor:pointer; {{ $h3 }} display:list-item;">{{ $group['title'] }}</summary>
                            <div style="overflow-x:auto; margin-top:8px;">
                                <table style="width:100%; border-collapse:collapse;">
                                    <thead>
                                        <tr>
                                            <th scope="col" style="{{ $th }}">Path</th>
                                            <th scope="col" style="{{ $th }} text-align:right;">Requests</th>
                                            <th scope="col" style="{{ $th }}">{{ $group['column'] }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach (array_slice($group['rows'], 0, 20) as $row)
                                            <tr>
                                                <th scope="row" style="{{ $td }} text-align:left; font-weight:400; overflow-wrap:anywhere;">{{ $row['path'] }}</th>
                                                <td style="{{ $num }}">{{ $n($row['count']) }}</td>
                                                <td style="{{ $td }}">
                                                    @if ($rule)
                                                        <code style="background:var(--headcount-fill); padding:1px 5px; border-radius:4px; font-size:12px;">{{ $row['rule'] }}</code>
                                                    @else
                                                        <span style="{{ $muted }} font-size:12px;">{{ $row['note'] }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endforeach
                </section>
            @endif
            </div>
            @endif
            </div>
            </ui-tab-content>
        </ui-tabs>

        <div v-pre style="display:contents;">{{-- Reopens the v-pre block for the rest of the report. --}}

        @if ($r['visitor_cap'])
            <p style="{{ $outside }}">Some days reached the visitor limit (headcount.limits.visitors_per_day), so their visitor counts are a minimum.</p>
        @endif
    @endif

    <footer style="{{ $outside }} border-top:1px solid var(--headcount-divider); padding-top:16px;">
        <p style="margin:0 0 6px;">
            <strong>How this is counted.</strong>
            A browser counts as a person once it shows a real browser's signs that day:
            @if ($status['source'] === 'log')
                it fetches the page's CSS, JavaScript or images.
            @else
                it sends the headers every current browser sends.
            @endif
            One that asks for the sitemap or robots.txt is a crawler, whatever it sends.
            Bots are named by user agent and, where the operator publishes its IP ranges, checked against them.
            No IP addresses or cookies are stored: visitors are a hash that changes every day.
        </p>
        <p style="margin:0;">
            @if ($status['first_date'])
                Recording since {{ \Carbon\Carbon::parse($status['first_date'])->format('j F Y') }}.
            @endif
            @if ($status['last_aggregate'] || $status['last_import'])
                Last counted {{ \Carbon\Carbon::createFromTimestamp(max((int) $status['last_aggregate'], (int) $status['last_import']))->diffForHumans() }}.
            @endif
            @if ($branded)
                Headcount by <a href="https://d3creative.uk/?utm_source=headcount&amp;utm_medium=cp&amp;utm_campaign=utility" target="_blank" rel="noopener" style="color:inherit; text-decoration:underline;">D3 Creative</a>.
            @endif
        </p>
    </footer>
</div>
</div>
@endsection
