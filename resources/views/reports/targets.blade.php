@extends('layouts.app')
@section('title', 'Targets')
@section('content')
@php $periods = ['month' => 'This month', 'last_month' => 'Last month', 'quarter' => 'This quarter', 'fy' => 'This financial year']; $tot = (object) ['t' => $rows->sum('target'), 'a' => $rows->sum('achieved')]; @endphp
<div class="page-head"><div><h1>Targets vs achieved</h1><div class="muted">{{ $label }}. Achieved = orders won (final value), by the date they were won.</div></div></div>
<nav class="chips">@foreach ($periods as $k => $l)<a class="chip" aria-current="{{ $period === $k ? 'true' : 'false' }}" href="{{ route('targets.index', ['period' => $k]) }}">{{ $l }}</a>@endforeach</nav>
<section class="card mt"><div class="card-h"><h2>Progress</h2><span class="muted">Sum @moneyShort($tot->a) of @moneyShort($tot->t){{ $tot->t ? ' · '.round($tot->a / $tot->t * 100).'%' : '' }}</span></div>
    <ul class="bars">@forelse ($rows as $r)
        <li><span>{{ $r->user->name }} <span class="muted small">{{ $r->user->branch?->name }} · {{ $r->orders }} order(s)</span></span>
            <meter min="0" max="{{ max(1, $r->target) }}" low="{{ max(1, $r->target) * 0.5 }}" high="{{ max(1, $r->target) * 0.9 }}" optimum="{{ max(1, $r->target) }}" value="{{ min($r->achieved, max(1, $r->target)) }}" aria-label="{{ $r->user->name }} progress"></meter>
            <span class="num">@moneyShort($r->achieved) / @moneyShort($r->target){{ $r->pct !== null ? ' · '.$r->pct.'%' : ' · no target' }}</span></li>
    @empty<li class="empty">No one to show.</li>@endforelse</ul>
</section>
@if ($editable->isNotEmpty())
<section class="card mt"><div class="card-h"><h2>Set monthly targets · {{ $fyLabel }}</h2><span class="muted small">Order value. Type 25 L, 1.2 Cr or 2500000.</span></div>
<form method="post" action="{{ route('targets.update') }}">@csrf
    @error('t')<p class="err">{{ $message }}</p>@enderror
    <div class="table-wrap hscroll"><table class="t targets">
        <thead><tr><th>Person</th>@foreach ($months as $m)<th class="r">{{ $m->format('M') }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($editable as $p)
            @php $mine = ($grid[$p->id] ?? collect())->keyBy('period'); @endphp
            <tr><th scope="row">{{ $p->name }}</th>
                @foreach ($months as $m)@php $k = $m->format('Y-m'); $v = $mine[$k]->value ?? null; @endphp
                <td><label class="sr-only" for="t-{{ $p->id }}-{{ $k }}">{{ $p->name }} {{ $m->format('M Y') }}</label><input id="t-{{ $p->id }}-{{ $k }}" class="num" name="t[{{ $p->id }}][{{ $k }}]" value="{{ $v ? App\Support\Money::short($v) : '' }}" inputmode="decimal" maxlength="14"></td>@endforeach</tr>
        @endforeach</tbody>
    </table></div>
    <button class="btn primary mt" type="submit">Save targets</button>
</form></section>
@endif
@endsection
