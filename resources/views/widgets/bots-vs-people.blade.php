{{-- Dashboard widget. v-pre and inline styles for the same reasons as the utility view. --}}
@php
    $t = $report['totals'];
    $colours = ['people' => '#15803d', 'suspect' => '#b45309', 'bots' => '#475569'];
@endphp
<div v-pre style="background:#ffffff; color:#1e293b; border:1px solid #e2e8f0; border-radius:10px; padding:16px 20px;">
    <div style="display:flex; justify-content:space-between; align-items:baseline; gap:12px; margin-bottom:12px;">
        <h2 style="font-size:15px; font-weight:600; color:#0f172a; margin:0;">Bots vs People</h2>
        <span style="font-size:12px; color:#475569;">Last {{ $report['days'] }} days</span>
    </div>

    @if (! $report['has_data'])
        <p style="font-size:13px; color:#475569; margin:0;">Nothing recorded yet.</p>
    @else
        <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:12px; margin-bottom:12px;">
            @foreach ([['people', 'People', $t['people_share']], ['suspect', 'Suspected bots', $t['suspect_share']], ['bots', 'Bots', $t['bots_share']]] as [$key, $label, $share])
                <div style="border-left:3px solid {{ $colours[$key] }}; padding-left:8px;">
                    <div style="font-size:12px; color:#334155;">{{ $label }}</div>
                    <div style="font-size:20px; font-weight:600; color:#0f172a; font-variant-numeric:tabular-nums;">{{ $share }}%</div>
                </div>
            @endforeach
        </div>

        <div aria-hidden="true" style="display:flex; height:10px; border-radius:5px; overflow:hidden; background:#e2e8f0; margin-bottom:12px;">
            @foreach (['people' => $t['people_share'], 'suspect' => $t['suspect_share'], 'bots' => $t['bots_share']] as $key => $share)
                @if ($share > 0)
                    <div style="width:{{ $share }}%; background:{{ $colours[$key] }};"></div>
                @endif
            @endforeach
        </div>

        <p style="font-size:13px; color:#475569; margin:0 0 4px;">
            {{ number_format($t['pages']) }} page requests.
            @if ($report['ai_bots'] !== [])
                Top AI crawler: {{ $report['ai_bots'][0]['name'] }} ({{ number_format($report['ai_bots'][0]['p']) }}).
            @endif
        </p>
    @endif

    <a href="{{ cp_route('utilities.bots-vs-people') }}?days=30" style="font-size:13px; color:#1d4ed8; text-decoration:underline;">View the full report</a>
</div>
