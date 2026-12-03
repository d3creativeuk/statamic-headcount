{{-- Dashboard widget. v-pre and inline styles for the same reasons as the utility view. --}}
@php
    $t = $report['totals'];
    // Colours as custom properties, as in the utility, so the stylesheet can
    // swap them for dark mode.
    $palette = \D3Creative\Headcount\View\Theme::variables();
    $colours = ['people' => 'var(--headcount-humans)', 'suspect' => 'var(--headcount-suspected)', 'bots' => 'var(--headcount-bots)'];
@endphp
<div v-pre data-headcount style="{{ $palette }} background:var(--headcount-card); color:var(--headcount-text); border:1px solid var(--headcount-card-border); border-radius:10px; padding:16px 20px;">
    <div style="display:flex; justify-content:space-between; align-items:baseline; gap:12px; margin-bottom:12px;">
        <h2 style="font-size:15px; font-weight:600; color:var(--headcount-heading); margin:0;">Headcount</h2>
        <span style="font-size:12px; color:var(--headcount-muted);">Last {{ $report['days'] }} days</span>
    </div>

    @if (! $report['has_data'])
        <p style="font-size:13px; color:var(--headcount-muted); margin:0;">Nothing recorded yet.</p>
    @else
        <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:12px; margin-bottom:12px;">
            @foreach ([['people', 'Humans', $t['people_share']], ['suspect', 'Suspected bots', $t['suspect_share']], ['bots', 'Bots', $t['bots_share']]] as [$key, $label, $share])
                <div style="border-left:3px solid {{ $colours[$key] }}; padding-left:8px;">
                    <div style="font-size:12px; color:var(--headcount-label);">{{ $label }}</div>
                    <div style="font-size:20px; font-weight:600; color:var(--headcount-heading); font-variant-numeric:tabular-nums;">{{ $share }}%</div>
                </div>
            @endforeach
        </div>

        {{-- End segments rounded rather than the bar clipped, which would clip the hover tips. --}}
        @php
            $segments = array_filter(['people' => [$t['people_share'], 'Humans'], 'suspect' => [$t['suspect_share'], 'Suspected bots'], 'bots' => [$t['bots_share'], 'Bots']], fn ($segment) => $segment[0] > 0);
            $before = 0;
        @endphp
        <div aria-hidden="true" style="display:flex; gap:2px; height:10px; margin-bottom:12px;">
            @foreach ($segments as $key => [$share, $label])
                <div {{ \D3Creative\Headcount\View\Tooltip::attributes($label . ': ' . number_format($t[$key]) . ' ' . \Illuminate\Support\Str::plural('page request', (int) $t[$key]) . ' (' . $share . '%)', ($before + $share / 2) / 100) }}
                     style="width:{{ $share }}%; background:{{ $colours[$key] }};{{ $loop->first ? ' border-top-left-radius:5px; border-bottom-left-radius:5px;' : '' }}{{ $loop->last ? ' border-top-right-radius:5px; border-bottom-right-radius:5px;' : '' }}"></div>
                @php $before += $share; @endphp
            @endforeach
        </div>

        <p style="font-size:13px; color:var(--headcount-muted); margin:0 0 4px;">
            {{ number_format($t['pages']) }} page requests.
            @if ($report['ai_bots'] !== [])
                Top AI crawler: {{ $report['ai_bots'][0]['name'] }} ({{ number_format($report['ai_bots'][0]['p']) }}).
            @endif
        </p>
    @endif

    <a href="{{ cp_route('utilities.headcount') }}?days=30" style="font-size:13px; color:var(--headcount-link); text-decoration:underline;">View the full report</a>
</div>
