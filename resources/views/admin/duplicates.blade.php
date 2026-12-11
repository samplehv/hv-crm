@extends('layouts.app')
@section('title', 'Possible duplicates')
@section('content')
@include('admin.nav')
<div class="page-head"><div><h1>Possible duplicates</h1><div class="muted">Clients with the same name (ignoring Pvt Ltd, punctuation and the like) or the same GSTIN, and contacts with the same mobile or email. Open each one and tidy up by hand: move projects and contacts to the one you keep.</div></div></div>
<div class="grid g2">
    <section class="card"><div class="card-h"><h2>Clients ({{ $clients->count() }})</h2></div>
        <ul class="list">@forelse ($clients as $g)
            <li><div class="main">@foreach ($g as $c)<a class="t" href="{{ route('clients.show', $c) }}">{{ $c->name }}</a><span class="m">{{ $c->city }}{{ $c->gstin ? ' · '.$c->gstin : '' }}</span>@endforeach</div></li>
        @empty<li class="empty">No look-alike clients.</li>@endforelse</ul></section>
    <section class="card"><div class="card-h"><h2>Contacts ({{ $contacts->count() }})</h2></div>
        <ul class="list">@forelse ($contacts as $g)
            <li><div class="main">@foreach ($g as $c)<a class="t" href="{{ route('contacts.show', $c) }}">{{ $c->name }}</a>@endforeach<span class="m">Same {{ $g->first()->phone && $g->pluck('phone')->unique()->count() === 1 ? 'mobile' : 'email' }}</span></div></li>
        @empty<li class="empty">No contacts share a mobile or email.</li>@endforelse</ul></section>
</div>
@endsection
