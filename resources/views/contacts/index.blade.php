@extends('layouts.app')
@section('title', 'Contacts')
@section('content')
<div class="page-head"><h1>Contacts</h1><div class="actions">@can('create', App\Models\Contact::class)<a class="btn primary sm" href="{{ route('contacts.create') }}">+ New contact</a>@endcan</div></div>
<form method="post" action="{{ route('contacts.search') }}">@csrf<label class="sr-only" for="cq">Search</label><input id="cq" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Search by name or designation"></form>
<div class="card mt"><ul class="list">
    @forelse ($contacts as $c)
        <li><span class="avatar sm grey" aria-hidden="true">{{ mb_strtoupper(mb_substr($c->name, 0, 1)) }}</span>
            <div class="main"><a class="t" href="{{ route('contacts.show', $c) }}">{{ $c->name }}</a><span class="m">{{ collect([$c->designation, $c->client?->name])->filter()->implode(' · ') }}</span></div>
            @if ($c->consent_withdrawn_at)<span class="badge warn">Consent withdrawn</span>@endif</li>
    @empty<li class="empty">No contacts you can see yet.</li>@endforelse
</ul></div>
@if ($contacts instanceof Illuminate\Pagination\LengthAwarePaginator)@include('partials.pagination', ['paginator' => $contacts])@endif
@endsection
