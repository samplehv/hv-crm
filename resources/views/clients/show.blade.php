@extends('layouts.app')
@section('title', 'Client')
@section('content')
<div class="page-head"><div><div class="eyebrow">{{ App\Models\Client::TYPES[$c->type] }}</div><h1>{{ $c->name }}</h1><div class="muted">{{ collect([$c->sector, $c->city])->filter()->implode(' · ') }}</div></div>
    <div class="actions">
        @if ($canEdit)<a class="btn sm" href="{{ route('clients.edit', $c) }}">Edit</a>@endif
        @if ($c->type === 'client')@can('create', App\Models\Project::class)<a class="btn primary sm" href="{{ route('projects.create', ['client' => $c->id]) }}">+ New project</a>@endcan @endif
    </div></div>
@if ($c->type !== 'client')
<div class="grid g4">
    <div class="card stat"><div class="k">{{ $c->type === 'consultant' ? 'Projects specified' : 'Times they beat us' }}</div><div class="v">{{ $projects->count() }}</div></div>
    @if ($c->type === 'consultant')
    <div class="card stat"><div class="k">Won</div><div class="v">{{ $projects->where('stage', 'won')->count() }}</div></div>
    <div class="card stat"><div class="k">Win rate</div><div class="v">{{ $winRate === null ? '—' : $winRate.'%' }}</div></div>
    <div class="card stat"><div class="k">Value won</div><div class="v">@moneyShort($projects->where('stage', 'won')->sum(fn ($p) => $p->displayValue()))</div></div>
    @endif
</div>
@endif
<div class="split mt">
    <section class="card"><div class="card-h"><h2>{{ $c->type === 'consultant' ? 'Projects specified' : ($c->type === 'competitor' ? 'Projects they won against us' : 'Projects') }}</h2></div>
        <ul class="list">@forelse ($projects as $p)
            <li><div class="main"><a class="t" href="{{ route('projects.show', $p) }}">{{ $p->name }}</a><span class="m">{{ $p->stageLabel() }} · {{ $p->owner?->name }}</span></div><div class="r num">@moneyShort($p->displayValue())</div></li>
        @empty<li class="empty">None yet.</li>@endforelse</ul></section>
    <aside class="stack">
        <section class="card"><div class="card-h"><h2>Contacts</h2>@can('create', App\Models\Contact::class)<a class="more" href="{{ route('contacts.create', ['client' => $c->id]) }}">+ Add</a>@endcan</div>
            <ul class="list">@forelse ($contacts as $p)
                <li><div class="main"><a class="t" href="{{ route('contacts.show', $p) }}">{{ $p->name }}</a><span class="m">{{ $p->designation }}</span></div></li>
            @empty<li class="empty">No contacts you can see.</li>@endforelse</ul></section>
        <section class="card"><dl class="kv"><dt>GSTIN</dt><dd>{{ $c->gstin ?? '—' }}</dd><dt>Address</dt><dd>{{ $c->address ?? '—' }}</dd></dl></section>
    </aside>
</div>
@endsection
