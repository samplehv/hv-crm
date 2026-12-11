@extends('layouts.app')
@section('title', 'Reports')
@section('content')
@php $stages = config("crm.pipelines.$pipeline.stages"); $maxV = max(1, (int) $byStage->max('v')); $maxL = max(1, (int) $lost->max('n')); @endphp
<div class="page-head"><div><h1>Reports</h1><div class="muted">Only projects you can see are counted.</div></div>
    <div class="actions">
        <a class="btn sm" href="{{ route('reports.week') }}">This week (Monday review)</a>
        <a class="btn sm" href="{{ route('reports.forecast') }}">Forecast</a>
        <a class="btn sm" href="{{ route('reports.winloss') }}">Win / loss</a>
        <a class="btn sm" href="{{ route('targets.index') }}">Targets</a>
        <a class="btn sm" href="{{ route('reports.monthly') }}">Monthly report</a>
        @if (auth()->user()->hasPerm('export.data'))
        <form method="post" action="{{ route('reports.export') }}" data-confirm="This export will be logged with your name and time. Continue?">@csrf<button class="btn sm" type="submit" data-keep>Export to Excel</button></form>
        @endif
    </div></div>
<nav class="chips">@foreach (config('crm.pipelines') as $k => $pl)<a class="chip" aria-current="{{ $pipeline === $k ? 'true' : 'false' }}" href="{{ route('reports.index', ['pipeline' => $k]) }}">{{ $pl['label'] }}</a>@endforeach</nav>
<div class="grid g2 mt">
    <section class="card"><div class="card-h"><h2>Open pipeline by stage</h2></div>
        <ul class="bars">@foreach ($stages as $k => $st)@if ($k !== 'won')
            @php $row = $byStage[$k] ?? null; @endphp
            <li><span>{{ $st['label'] }} <span class="muted small">({{ $row->n ?? 0 }})</span></span><meter min="0" max="{{ $maxV }}" value="{{ (int) ($row->v ?? 0) }}" aria-label="{{ $st['label'] }} value"></meter><span class="num">@moneyShort((int) ($row->v ?? 0))</span></li>
        @endif @endforeach</ul></section>
    <section class="card"><div class="card-h"><h2>Why we lost (12 months)</h2></div>
        <ul class="bars">@forelse ($lost as $l)
            <li><span>{{ $l->lost_reason ?? 'Not given' }}</span><meter class="lost" min="0" max="{{ $maxL }}" value="{{ $l->n }}" aria-label="{{ $l->lost_reason }} count"></meter><span class="num">{{ $l->n }} · @moneyShort((int) $l->v)</span></li>
        @empty<li class="empty">No lost projects yet.</li>@endforelse</ul></section>
    <section class="card"><div class="card-h"><h2>Win rate by sector (12 months)</h2></div>
        <ul class="bars">@forelse ($closed as $s)
            <li><span>{{ $s->sector ?? 'Other' }}</span><meter min="0" max="{{ $s->n }}" value="{{ $s->won }}"></meter><span class="num">{{ round($s->won / max(1, $s->n) * 100) }}% <span class="muted small">({{ $s->won }}/{{ $s->n }})</span></span></li>
        @empty<li class="empty">No closed projects yet.</li>@endforelse</ul></section>
    <section class="card"><div class="card-h"><h2>Competitors who beat us</h2></div>
        <ul class="list">@forelse ($competitors as $c)<li><div class="main"><span class="t">{{ $c->winningCompetitor?->name }}</span></div><div class="r">{{ $c->n }} {{ Str::plural('time', $c->n) }}</div></li>@empty<li class="empty">None recorded.</li>@endforelse</ul></section>
    <section class="card"><div class="card-h"><h2>Consultants who bring work</h2></div>
        <div class="table-wrap"><table class="t"><thead><tr><th>Consultant</th><th class="r">Projects</th><th class="r">Won</th><th class="r">Value</th></tr></thead>
        <tbody>@forelse ($consultants as $c)<tr><td>@if ($c->consultant)<a href="{{ route('clients.show', $c->consultant_id) }}">{{ $c->consultant->name }}</a>@endif</td><td class="r">{{ $c->n }}</td><td class="r">{{ $c->won }}</td><td class="r num">@moneyShort((int) $c->v)</td></tr>@empty<tr><td colspan="4" class="empty">None yet.</td></tr>@endforelse</tbody></table></div></section>
    <section class="card"><div class="card-h"><h2>Open pipeline by owner</h2></div>
        <div class="table-wrap"><table class="t"><thead><tr><th>Owner</th><th class="r">Projects</th><th class="r">Value</th></tr></thead>
        <tbody>@foreach ($owners as $o)<tr><td>{{ $o->owner?->name ?? 'No owner' }}</td><td class="r">{{ $o->n }}</td><td class="r num">@moneyShort((int) $o->v)</td></tr>@endforeach</tbody></table></div></section>
</div>
@endsection
