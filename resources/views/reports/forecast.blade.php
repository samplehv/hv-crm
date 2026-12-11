@extends('layouts.app')
@section('title', 'Forecast')
@section('content')
@php $cats = ['Commit', 'Best Case', 'Pipeline']; @endphp
<div class="page-head"><div><h1>Forecast</h1><div class="muted">Open projects you can see, by expected close month. Commit = 80%+ stages, Best Case = 50%+, Pipeline = the rest, unless the owner set it on the project. Weighted = value × stage probability.</div></div>
    <div class="actions"><a class="btn sm" href="{{ route('reports.index') }}">All reports</a></div></div>
<div class="grid g3">
    <div class="card stat"><div class="k">Commit</div><div class="v">@moneyShort($totals['Commit'])</div><div class="s">all open months</div></div>
    <div class="card stat"><div class="k">Commit + best case</div><div class="v">@moneyShort($totals['Commit'] + $totals['Best Case'])</div><div class="s">upside</div></div>
    <div class="card stat"><div class="k">Weighted pipeline</div><div class="v">@moneyShort($totals['weighted'])</div><div class="s">{{ $totals['n'] }} projects</div></div>
</div>
<div class="card flat mt"><div class="table-wrap"><table class="t cards">
    <thead><tr><th>Close month</th>@foreach ($cats as $c)<th class="r">{{ $c }}</th>@endforeach<th class="r">Weighted</th><th class="r">Projects</th></tr></thead>
    <tbody>@foreach ($months as $r)
        @continue($r['n'] === 0 && in_array($r['label'], ['Close date passed', 'Later', 'No close date'], true))
        <tr><td><strong>{{ $r['label'] }}</strong>@if ($r['label'] === 'Close date passed' && $r['n'])<span class="badge warn">update the dates</span>@endif</td>
            @foreach ($cats as $c)<td class="r num" data-l="{{ $c }}">{{ $r[$c] ? \App\Support\Money::short($r[$c]) : '—' }}</td>@endforeach
            <td class="r num" data-l="Weighted">{{ $r['weighted'] ? \App\Support\Money::short($r['weighted']) : '—' }}</td><td class="r num" data-l="Projects">{{ $r['n'] }}</td></tr>
    @endforeach</tbody>
    <tfoot><tr><td><strong>Total</strong></td>@foreach ($cats as $c)<td class="r num"><strong>@moneyShort($totals[$c])</strong></td>@endforeach<td class="r num"><strong>@moneyShort($totals['weighted'])</strong></td><td class="r num">{{ $totals['n'] }}</td></tr></tfoot>
</table></div></div>
<section class="card mt"><div class="card-h"><h2>By owner · {{ $quarter }}</h2></div>
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Owner</th>@foreach ($cats as $c)<th class="r">{{ $c }}</th>@endforeach<th class="r">Weighted</th></tr></thead>
        <tbody>@forelse ($owners as $o)
            <tr><td>{{ $o['name'] }}</td>@foreach ($cats as $c)<td class="r num">{{ $o[$c] ? \App\Support\Money::short($o[$c]) : '—' }}</td>@endforeach<td class="r num">@moneyShort($o['weighted'])</td></tr>
        @empty<tr><td colspan="5" class="empty">No open projects closing this quarter.</td></tr>@endforelse</tbody>
    </table></div>
</section>
@endsection
