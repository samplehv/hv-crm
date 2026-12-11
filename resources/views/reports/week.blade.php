@extends('layouts.app')
@section('title', 'This week')
@section('content')
@php
    $label = fn ($f) => ['stage' => 'Stage', 'value' => 'Value', 'final_value' => 'Final value', 'expected_close' => 'Close date', 'bid_due' => 'Bid due', 'owner_id' => 'Owner', 'forecast_override' => 'Forecast', 'created' => 'New'][$f] ?? $f;
    $stageName = function ($k, $p) { if ($k === 'lost') return 'Lost'; return $p?->stages()[$k]['label'] ?? $k; };
    $users = App\Models\User::pluck('name', 'id');
@endphp
<div class="page-head"><div><div class="eyebrow">{{ $from->format('d M') }} – {{ $to->format('d M Y') }}</div><h1>What changed this week</h1></div>
    <div class="actions"><a class="btn sm" href="{{ route('reports.week', ['weeks_ago' => $ago + 1]) }}">‹ Earlier</a>@if ($ago > 0)<a class="btn sm" href="{{ route('reports.week', ['weeks_ago' => $ago - 1]) }}">Later ›</a>@endif</div></div>
<div class="grid g4">
    <div class="card stat"><div class="k">New pipeline</div><div class="v">@moneyShort($tiles['new_value'])</div><div class="s">{{ $tiles['new'] }} new</div></div>
    <div class="card stat"><div class="k">Won</div><div class="v">{{ $tiles['won'] }}</div></div>
    <div class="card stat"><div class="k">Lost</div><div class="v">{{ $tiles['lost'] }}</div></div>
    <div class="card stat"><div class="k">Dates pushed out</div><div class="v">{{ $tiles['pushed'] }}</div></div>
</div>
<div class="card flat mt"><div class="table-wrap"><table class="t cards">
    <thead><tr><th>Project</th><th>Owner</th><th>Changes</th></tr></thead>
    <tbody>@forelse ($changes as $rows)
        @php $p = $rows->first()->project; @endphp
        <tr><td><a href="{{ route('projects.show', $p) }}"><strong>{{ $p->name }}</strong></a><div class="small muted">{{ $p->client?->name }}</div></td>
            <td data-l="Owner">{{ $p->owner?->name }}</td>
            <td>@foreach ($rows as $c)
                @if ($c->field === 'created')<span class="badge brand">New</span>
                @elseif ($c->field === 'stage')<span class="badge {{ $c->new_value === 'won' ? 'ok' : ($c->new_value === 'lost' ? 'bad' : '') }}">Stage ▸ {{ $stageName($c->old_value, $p) }} → {{ $stageName($c->new_value, $p) }}</span>
                @elseif (in_array($c->field, ['value', 'final_value'], true))<span class="badge {{ (int) $c->new_value >= (int) $c->old_value ? 'ok' : 'bad' }}">{{ $label($c->field) }} {{ (int) $c->new_value >= (int) $c->old_value ? '▲' : '▼' }} @moneyShort((int) $c->old_value) → @moneyShort((int) $c->new_value)</span>
                @elseif ($c->field === 'forecast_override')<span class="badge">Forecast {{ $c->old_value ?? 'auto' }} → {{ $c->new_value ?? 'auto' }}</span>
                @elseif ($c->field === 'owner_id')<span class="badge">Owner {{ $users[$c->old_value] ?? '—' }} → {{ $users[$c->new_value] ?? '—' }}</span>
                @else<span class="badge {{ $c->old_value && $c->new_value > $c->old_value ? 'warn' : '' }}">{{ $label($c->field) }} {{ $c->old_value ? \Illuminate\Support\Carbon::parse($c->old_value)->format('d M') : '—' }} → {{ $c->new_value ? \Illuminate\Support\Carbon::parse($c->new_value)->format('d M') : '—' }}</span>@endif
            @endforeach</td></tr>
    @empty<tr><td colspan="3" class="empty">No changes this week.</td></tr>@endforelse</tbody>
</table></div></div>
@endsection
