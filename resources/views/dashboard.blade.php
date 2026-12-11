@extends('layouts.app')
@section('title', 'My Day')
@section('content')
@php
    $u = auth()->user();
    $max = max(1, max($trend)); $n = count($trend);
    $pts = collect($trend)->map(fn ($v, $i) => round($i * 300 / max(1, $n - 1), 1).','.round(52 - $v / $max * 46, 1))->implode(' ');
    $hour = (int) now()->format('G');
@endphp
<div class="page-head">
    <div>
        <div class="eyebrow">{{ now()->format('l, d M Y') }}</div>
        <h1>Good {{ $hour < 12 ? 'morning' : ($hour < 17 ? 'afternoon' : 'evening') }}, {{ strtok($u->name, ' ') }}</h1>
    </div>
    <div class="actions hide-sm">
        @can('create', App\Models\Project::class)<a class="btn primary" href="{{ route('projects.create') }}">+ New project</a>@endcan
    </div>
</div>

<div class="grid g3">
    <div class="card">
        <div class="card-h"><h2>Open pipeline</h2><span class="more muted small">{{ $u->scope() === 'own' ? 'Yours' : ($u->scope() === 'branch' ? 'Your branch' : 'All branches') }}</span></div>
        <div class="big">@moneyShort($pipeline)</div>
        <div class="muted">{{ $openCount }} open {{ Str::plural('project', $openCount) }}</div>
        <svg class="spark" viewBox="0 0 300 56" preserveAspectRatio="none" role="img" aria-label="Open pipeline over the last 8 weeks">
            <polyline points="0,56 {{ $pts }} 300,56" fill="#EEF6FC" stroke="none"/>
            <polyline points="{{ $pts }}" fill="none" stroke="#0266A9" stroke-width="2" vector-effect="non-scaling-stroke"/>
        </svg>
    </div>
    <div class="grid g4 g2-inner">
        <a class="card stat" href="{{ auth()->user()->hasPerm('reports.view') ? route('reports.forecast') : route('projects.index', ['view' => 'open']) }}"><div class="k">Commit</div><div class="v">@moneyShort($commit)</div><div class="s">Forecast: Commit</div></a>
        <a class="card stat" href="{{ route('projects.index', ['view' => 'won']) }}"><div class="k">Won this month</div><div class="v">@moneyShort($wonValue)</div><div class="s">{{ $wonCount }} {{ Str::plural('project', $wonCount) }}</div></a>
        <a class="card stat" href="{{ route('projects.index', ['view' => 'week']) }}"><div class="k">Bids due in 7 days</div><div class="v">{{ $bids->count() }}</div><div class="s">Open tenders</div></a>
        <a class="card stat" href="{{ route('projects.index', ['view' => 'stale']) }}"><div class="k">No activity 14 d</div><div class="v">{{ $stale->count() }}</div><div class="s">Needs a follow-up</div></a>
    </div>
    <div class="card">
        <div class="card-h"><h2>Today's follow-ups</h2>@if ($tasks->count())<span class="count {{ $tasks->contains(fn ($t) => $t->isOverdue()) ? 'red' : 'blue' }}">{{ $tasks->count() }}</span>@endif<a class="more" href="{{ route('tasks.index') }}">All tasks</a></div>
        <ul class="list">
            @forelse ($tasks as $t)
                <li>
                    <form method="post" action="{{ route('tasks.toggle', $t) }}">@csrf<button class="tick miss" type="submit" aria-label="Mark “{{ $t->title }}” done"></button></form>
                    <div class="main"><span class="t">{{ $t->title }}</span>
                        <span class="m">@if ($t->project)<a href="{{ route('projects.show', $t->project) }}">{{ $t->project->name }}</a> · @endif{{ $t->isOverdue() ? 'Overdue since '.$t->due_on->format('d M') : 'Today' }}</span></div>
                </li>
            @empty
                <li class="empty">Nothing due today. Nice.</li>
            @endforelse
        </ul>
    </div>
</div>

<div class="grid g3 mt">
    <div class="card">
        <div class="card-h"><h2>Bids due this week</h2><a class="more" href="{{ route('projects.index', ['view' => 'week']) }}">View list</a></div>
        <ul class="list">
            @forelse ($bids as $p)
                @php $miss = $p->nextStage() ? count($p->missingFor($p->nextStage())) : 0; @endphp
                <li><div class="main"><a class="t" href="{{ route('projects.show', $p) }}">{{ $p->name }}</a>
                    <span class="m">{{ $p->client?->name }} · {{ $p->stageLabel() }}@if ($miss) · <span class="badge warn">{{ $miss }} to fill</span>@endif</span></div>
                    <div class="r">@include('partials.due', ['date' => $p->bid_due, 'label' => 'Due'])</div></li>
            @empty
                <li class="empty">No bids due in the next 7 days.</li>
            @endforelse
        </ul>
    </div>

    @if ($u->hasPerm('quotes.approve'))
    <div class="card">
        <div class="card-h"><h2>Waiting for my approval</h2>@if ($approvals->count())<span class="count red">{{ $approvals->count() }}</span>@endif<a class="more" href="{{ route('approvals') }}">Approvals</a></div>
        <ul class="list">
            @forelse ($approvals as $q)
                <li><div class="main"><a class="t" href="{{ route('quotes.show', $q) }}">{{ $q->project->name }} · {{ $q->label() }}</a>
                    <span class="m">Sent {{ $q->submitted_at?->diffForHumans() }}</span></div></li>
            @empty
                <li class="empty">No quotes waiting.</li>
            @endforelse
        </ul>
    </div>
    @endif

    <div class="card">
        <div class="card-h"><h2>EMD and PBG alerts</h2><a class="more" href="{{ route('guarantees.index') }}">Tracker</a></div>
        <ul class="list">
            @forelse ($guarantees as $g)
                @php $d = $g->daysLeft(); @endphp
                <li><div class="main"><a class="t" href="{{ route('projects.show', [$g->project, 'tab' => 'tender']) }}">{{ $g->kind }} · {{ $g->project->name }}</a>
                    <span class="m">@money($g->amount) · {{ $g->kind === 'EMD' ? 'refund due' : 'expires' }} {{ $g->due_on?->format('d M Y') }}</span></div>
                    <div class="r"><span class="badge {{ $d <= 7 ? 'bad' : ($d <= 15 ? 'warn' : 'brand') }}">{{ $d < 0 ? abs($d).' d overdue' : 'in '.$d.' d' }}</span></div></li>
            @empty
                <li class="empty">Nothing due in the next 30 days.</li>
            @endforelse
        </ul>
    </div>

    <div class="card">
        <div class="card-h"><h2>No activity in 14 days</h2><a class="more" href="{{ route('projects.index', ['view' => 'stale']) }}">View list</a></div>
        <ul class="list">
            @forelse ($stale as $p)
                <li><div class="main"><a class="t" href="{{ route('projects.show', $p) }}">{{ $p->name }}</a>
                    <span class="m">{{ $p->client?->name }} · last activity {{ $p->last_activity_at?->diffForHumans() ?? 'never' }}</span></div></li>
            @empty
                <li class="empty">Every open project has recent activity.</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
