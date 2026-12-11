@extends('layouts.app')
@section('title', 'Clients')
@section('content')
<div class="page-head"><div><h1>Clients</h1></div>
    <div class="actions">@can('create', App\Models\Client::class)<a class="btn primary sm" href="{{ route('clients.create', ['type' => $type]) }}">+ New {{ strtolower(App\Models\Client::TYPES[$type]) }}</a>@endcan</div></div>
<nav class="chips">@foreach (App\Models\Client::TYPES as $k => $l)<a class="chip" aria-current="{{ $type === $k ? 'true' : 'false' }}" href="{{ route('clients.index', ['type' => $k]) }}">{{ $l }}s</a>@endforeach</nav>
<form class="mt" method="get"><input type="hidden" name="type" value="{{ $type }}"><label class="sr-only" for="cq">Search</label><input id="cq" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Search by name"></form>
<div class="card flat mt"><div class="table-wrap"><table class="t cards">
    <thead><tr><th>Name</th><th>Sector</th><th>City</th><th class="r">Projects</th><th class="r">Contacts</th></tr></thead>
    <tbody>@forelse ($clients as $c)
        <tr><td><a href="{{ route('clients.show', $c) }}"><strong>{{ $c->name }}</strong></a></td><td data-l="Sector">{{ $c->sector ?? '—' }}</td><td data-l="City">{{ $c->city ?? '—' }}</td><td class="r" data-l="Projects">{{ $c->projects_count }}</td><td class="r" data-l="Contacts">{{ $c->contacts_count }}</td></tr>
    @empty<tr><td colspan="5" class="empty">No {{ strtolower(App\Models\Client::TYPES[$type]) }}s yet.</td></tr>@endforelse</tbody>
</table></div></div>
@include('partials.pagination', ['paginator' => $clients])
@endsection
