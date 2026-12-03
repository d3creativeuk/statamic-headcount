{{-- Dashboard widget. v-pre and inline styles for the same reasons as the utility view. --}}
@php
    $t = $report['totals'];
    // One custom property per type of traffic, set on the root below, so a
    // colourway can be tried by editing three values on that element.
    $palette = '--headcount-humans:#456990; --headcount-suspected:#EF767A; --headcount-bots:#49BEAA;';
    $colours = ['people' => 'var(--headcount-humans)', 'suspect' => 'var(--headcount-suspected)', 'bots' => 'var(--headcount-bots)'];
@endphp
<div v-pre style="{{ $palette }} background:#ffffff; color:#1e293b; border:1px solid #e2e8f0; border-radius:10px; padding:16px 20px;">
    <div style="display:flex; justify-content:space-between; align-items:baseline; gap:12px; margin-bottom:12px;">
        <h2 style="font-size:15px; font-weight:600; color:#0f172a; margin:0;">Headcount</h2>
        <span style="font-size:12px; color:#475569;">Last {{ $report['days'] }} days</span>
    </div>

    @if (! $report['has_data'])
        <p style="font-size:13px; color:#475569; margin:0;">Nothing recorded yet.</p>
    @else
        <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:12px; margin-bottom:12px;">
            @foreach ([['people', 'Humans', $t['people_share']], ['suspect', 'Suspected bots', $t['suspect_share']], ['bots', 'Bots', $t['bots_share']]] as [$key, $label, $share])
                <div style="border-left:3px solid {{ $colours[$key] }}; padding-left:8px;">
                    <div style="font-size:12px; color:#334155;">{{ $label }}</div>
                    <div style="font-size:20px; font-weight:600; color:#0f172a; font-variant-numeric:tabular-nums;">{{ $share }}%</div>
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

        <p style="font-size:13px; color:#475569; margin:0 0 4px;">
            {{ number_format($t['pages']) }} page requests.
            @if ($report['ai_bots'] !== [])
                Top AI crawler: {{ $report['ai_bots'][0]['name'] }} ({{ number_format($report['ai_bots'][0]['p']) }}).
            @endif
        </p>
    @endif

    <a href="{{ cp_route('utilities.headcount') }}?days=30" style="font-size:13px; color:#1d4ed8; text-decoration:underline;">View the full report</a>
</div>
