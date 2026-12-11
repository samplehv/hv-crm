@extends('layouts.app')
@section('title', 'Search')
@section('content')
<div class="page-head"><h1>Search</h1></div>
<form method="post" action="{{ route('search') }}">@csrf<label class="sr-only" for="sq">Search</label><input id="sq" type="search" name="q" value="{{ $q }}" placeholder="Projects, tender IDs, clients, contacts" autofocus></form>
@if (mb_strlen($q) >= 2)
<div class="grid g3 mt">
    <section class="card"><div class="card-h"><h2>Projects</h2></div><ul class="list">@forelse ($projects as $p)<li><div class="main"><a class="t" href="{{ route('projects.show', $p) }}">{{ $p->name }}</a><span class="m">{{ $p->client?->name }} · {{ $p->stageLabel() }}</span></div></li>@empty<li class="empty">No matches.</li>@endforelse</ul></section>
    <section class="card"><div class="card-h"><h2>Clients</h2></div><ul class="list">@forelse ($clients as $c)<li><div class="main"><a class="t" href="{{ route('clients.show', $c) }}">{{ $c->name }}</a><span class="m">{{ App\Models\Client::TYPES[$c->type] }}</span></div></li>@empty<li class="empty">No matches.</li>@endforelse</ul></section>
    <section class="card"><div class="card-h"><h2>Contacts</h2></div><ul class="list">@forelse ($contacts as $c)<li><div class="main"><a class="t" href="{{ route('contacts.show', $c) }}">{{ $c->name }}</a><span class="m">{{ $c->client?->name }}</span></div></li>@empty<li class="empty">No matches.</li>@endforelse</ul></section>
</div>
@elseif ($q !== '')<p class="muted mt">Type at least 2 letters.</p>@endif
@endsection
