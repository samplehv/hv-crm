@extends('layouts.app')
@section('title', 'Win / loss')
@section('content')
@php $periods = ['month' => 'This month', 'last_month' => 'Last month', 'quarter' => 'This quarter', 'fy' => 'This financial year']; $maxN = max(1, $rows->max(fn ($r) => $r->won + $r->lost)); @endphp
<div class="page-head"><div><h1>Win / loss analysis</h1><div class="muted">{{ $label }} · projects closed in this period that you can see.</div></div>
    <div class="actions"><a class="btn sm" href="{{ route('reports.index') }}">All reports</a></div></div>
<div class="grid g3">
    <div class="card stat"><div class="k">Won</div><div class="v">{{ $summary['won'] }}</div><div class="s">@moneyShort($summary['won_value'])</div></div>
    <div class="card stat"><div class="k">Lost</div><div class="v">{{ $summary['lost'] }}</div><div class="s">@moneyShort($summary['lost_value'])</div></div>
    <div class="card stat"><div class="k">Win rate</div><div class="v">{{ $summary['win_rate'] !== null ? $summary['win_rate'].'%' : '—' }}</div><div class="s">by count</div></div>
</div>
<nav class="chips mt">@foreach ($periods as $k => $l)<a class="chip" aria-current="{{ $period === $k ? 'true' : 'false' }}" href="{{ route('reports.winloss', ['group' => $group, 'period' => $k]) }}">{{ $l }}</a>@endforeach</nav>
<nav class="chips">@foreach (App\Support\Performance::GROUPS as $k => $l)<a class="chip" aria-current="{{ $group === $k ? 'true' : 'false' }}" href="{{ route('reports.winloss', ['group' => $k, 'period' => $period]) }}">By {{ mb_strtolower($l) }}</a>@endforeach</nav>
<div class="card flat mt"><div class="table-wrap"><table class="t cards">
    <thead><tr><th>{{ App\Support\Performance::GROUPS[$group] }}</th>@if (! in_array($group, ['reason', 'competitor'], true))<th class="r">Won</th>@endif<th class="r">Lost</th>@if (! in_array($group, ['reason', 'competitor'], true))<th class="r">Win rate</th><th class="r">Won value</th>@endif<th class="r">Lost value</th><th></th></tr></thead>
    <tbody>@forelse ($rows as $r)
        <tr><td><strong>{{ $r->label }}</strong></td>
            @if (! in_array($group, ['reason', 'competitor'], true))<td class="r num" data-l="Won">{{ $r->won }}</td>@endif
            <td class="r num" data-l="Lost">{{ $r->lost }}</td>
            @if (! in_array($group, ['reason', 'competitor'], true))<td class="r num" data-l="Win rate">{{ $r->rate !== null ? $r->rate.'%' : '—' }}</td><td class="r num" data-l="Won value">@moneyShort($r->won_v)</td>@endif
            <td class="r num" data-l="Lost value">@moneyShort($r->lost_v)</td>
            <td><meter class="{{ in_array($group, ['reason', 'competitor'], true) ? 'lost' : '' }}" min="0" max="{{ $maxN }}" value="{{ in_array($group, ['reason', 'competitor'], true) ? $r->lost : $r->won }}" aria-hidden="true"></meter></td></tr>
    @empty<tr><td colspan="7" class="empty">No closed projects in this period.</td></tr>@endforelse</tbody>
</table></div></div>
@endsection
