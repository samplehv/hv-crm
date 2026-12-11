@extends('layouts.app')
@section('title', 'AMC · '.$a->site)
@section('content')
@php $d = $a->daysLeft(); @endphp
<div class="page-head">
    <div><div class="eyebrow"><a href="{{ route('amc.index') }}">AMC contracts</a></div><h1>{{ $a->site }}</h1>
        <span class="badge {{ match ($a->status) { 'active' => ($d <= 30 ? 'warn' : 'ok'), 'renewed' => 'brand', default => '' } }}">{{ App\Models\AmcContract::STATUS[$a->status] }}</span>
        @if ($a->status === 'active')<span class="muted small">· {{ $d < 0 ? 'ended '.abs($d).' days ago' : 'ends in '.$d.' days' }}</span>@endif</div>
    <div class="actions">
        @if ($canEdit)
            <a class="btn sm" href="{{ route('service.create', ['amc_id' => $a->id, 'kind' => 'pm_visit']) }}">Plan PM visit</a>
            <a class="btn sm" href="{{ route('service.create', ['amc_id' => $a->id]) }}">Log complaint</a>
            <a class="btn sm" href="{{ route('amc.edit', $a) }}">Edit</a>
        @endif
    </div>
</div>
<div class="grid g2">
    <section class="card"><div class="card-h"><h2>Contract</h2></div>
        <dl class="kv">
            <dt>Client</dt><dd><a href="{{ route('clients.show', $a->client) }}">{{ $a->client->name }}</a></dd>
            @if ($a->project)<dt>Project</dt><dd><a href="{{ route('projects.show', $a->project) }}">{{ $a->project->name }}</a></dd>@endif
            <dt>Contract no.</dt><dd>{{ $a->contract_no ?: '—' }}</dd>
            <dt>Type</dt><dd>{{ App\Models\AmcContract::KINDS[$a->kind] ?? $a->kind }}</dd>
            <dt>Equipment</dt><dd>{{ $a->equipment ?: '—' }}</dd>
            <dt>Period</dt><dd>@date($a->start_on) to @date($a->end_on)</dd>
            <dt>Value</dt><dd class="num">@money($a->value)</dd>
            <dt>Owner</dt><dd>{{ $a->owner?->name }}</dd>
            @if ($a->renewedFrom)<dt>Renewal of</dt><dd><a href="{{ route('amc.show', $a->renewedFrom) }}">{{ $a->renewedFrom->label() }}</a></dd>@endif
            @if ($renewal)<dt>Renewed as</dt><dd><a href="{{ route('amc.show', $renewal) }}">{{ $renewal->label() }}</a></dd>@endif
        </dl>
        @if ($a->notes)<p class="body mt">{{ $a->notes }}</p>@endif
    </section>
    <section class="card"><div class="card-h"><h2>PM visits</h2></div>
        <p><strong class="num">{{ $visits['done'] }}</strong> done of <strong class="num">{{ $visits['planned'] }}</strong> planned. {{ $visits['due'] }} should be done by today.
            @if ($a->status === 'active' && $visits['done'] < $visits['due'])<span class="badge warn">{{ $visits['due'] - $visits['done'] }} behind</span>@endif</p>
        @if ($canEdit && in_array($a->status, ['active', 'expired'], true))
        <form method="post" action="{{ route('amc.renew', $a) }}" class="mt">@csrf
            <div class="sect-label">Renew for the next year</div>
            <div class="btnrow"><label class="sr-only" for="renew-value">Renewal value</label><input id="renew-value" name="value" class="inl" inputmode="numeric" value="{{ $a->value }}" placeholder="Value">
                <button class="btn primary sm" type="submit">Renew</button></div>
            <div class="help">Creates a new contract from @date($a->end_on->copy()->addDay()) to @date($a->end_on->copy()->addYear()).</div>
        </form>
        @endif
    </section>
</div>
<section class="card mt"><div class="card-h"><h2>Tickets and visits</h2></div>
    <ul class="list">@forelse ($tickets as $t)
        <li><div class="main"><a class="t" href="{{ route('service.show', $t) }}">#{{ $t->id }} {{ $t->title }}</a>
            <span class="m">{{ App\Models\ServiceTicket::KINDS[$t->kind] }} · {{ App\Models\ServiceTicket::STATUS[$t->status] }} · {{ $t->assignee?->name ?? 'Unassigned' }} · {{ $t->created_at->format('d M Y') }}</span></div>
            @if ($t->isOverdue())<span class="badge bad">Overdue</span>@endif</li>
    @empty<li class="empty">No tickets yet.</li>@endforelse</ul>
</section>
@endsection
