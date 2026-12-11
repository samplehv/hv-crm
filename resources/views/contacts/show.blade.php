@extends('layouts.app')
@section('title', 'Contact')
@section('content')
<div class="page-head"><div><div class="eyebrow">Contact</div><h1>{{ $c->name }}</h1><div class="muted">{{ $c->designation }}@if ($c->client) · <a href="{{ route('clients.show', $c->client) }}">{{ $c->client->name }}</a>@endif</div></div>
    <div class="actions">@if ($canEdit)<a class="btn sm" href="{{ route('contacts.edit', $c) }}">Edit</a>@endif</div></div>
<div class="split">
    <div class="stack">
        <section class="card">
            @if ($c->canBeContacted())
            <div class="btnrow">
                @if ($c->phone)<a class="btn" href="tel:{{ $c->phone }}">@include('partials.icon', ['i' => 'phone']) Call</a>
                <a class="btn wa" href="https://wa.me/{{ $c->whatsappNumber() }}" target="_blank" rel="noopener noreferrer">@include('partials.icon', ['i' => 'wa']) WhatsApp</a>@endif
                @if ($c->email)<a class="btn" href="mailto:{{ $c->email }}">@include('partials.icon', ['i' => 'mail']) Email</a>@endif
            </div>
            @else
            <div class="banner">This person withdrew consent on {{ $c->consent_withdrawn_at->format('d M Y') }}. Don't call, message or email them.</div>
            @endif
            <dl class="kv mt"><dt>Phone</dt><dd>{{ $c->displayPhone() ?? '—' }}</dd><dt>Email</dt><dd>{{ $c->email ?? '—' }}</dd><dt>Owner</dt><dd>{{ $c->owner?->name ?? '—' }}</dd></dl>
        </section>
        <section class="card"><div class="card-h"><h2>Projects</h2></div>
            <ul class="list">@forelse ($projects as $p)<li><div class="main"><a class="t" href="{{ route('projects.show', $p) }}">{{ $p->name }}</a><span class="m">{{ $p->stageLabel() }}</span></div></li>@empty<li class="empty">Not on any project you can see.</li>@endforelse</ul></section>
    </div>
    <aside class="stack">
        <section class="card"><div class="card-h"><h2>Consent and source</h2></div>
            <dl class="kv"><dt>Source</dt><dd>{{ $c->source ?? '—' }}</dd><dt>Collected on</dt><dd>@date($c->collected_on)</dd><dt>Purpose</dt><dd>{{ $c->purpose }}</dd>
                <dt>Consent</dt><dd>{{ $c->consent_withdrawn_at ? 'Withdrawn '.$c->consent_withdrawn_at->format('d M Y') : 'Not withdrawn' }}</dd>
                <dt>WhatsApp messages</dt><dd>{{ $c->whatsapp_consent_at ? 'Agreed '.$c->whatsapp_consent_at->format('d M Y') : 'Not recorded' }}</dd></dl>
            @if ($canEdit && ! $c->consent_withdrawn_at)
            <form method="post" action="{{ route('contacts.whatsapp', $c) }}" class="mt">@csrf<input type="hidden" name="consent" value="{{ $c->whatsapp_consent_at ? 0 : 1 }}"><button class="btn sm" type="submit">{{ $c->whatsapp_consent_at ? 'Remove WhatsApp consent' : 'Record WhatsApp consent' }}</button></form>
            @endif
            @if ($canEdit && ! $c->consent_withdrawn_at)
            <form method="post" action="{{ route('contacts.withdraw', $c) }}" class="mt" data-confirm="Record that {{ $c->name }} withdrew consent? Calls, WhatsApp and email will be turned off.">@csrf<button class="btn sm" type="submit">Record consent withdrawal</button></form>
            @endif
            @if ($canErase)
            <form method="post" action="{{ route('admin.data.export', $c) }}" class="mt">@csrf<button class="btn sm" type="submit">Export this person's data</button></form>
            <details class="mt"><summary class="btn sm danger">Erase personal data</summary>
                <form method="post" action="{{ route('contacts.erase', $c) }}" class="mt">@csrf
                    <p class="small muted">Wipes name, phone, email and call notes. A blank record stays so the erasure is provable. This cannot be undone.</p>
                    <div class="field"><label for="confirm_name">Type “{{ $c->name }}” to confirm</label><input id="confirm_name" name="confirm_name" required autocomplete="off"></div>
                    <button class="btn danger" type="submit">Erase</button></form></details>
            @endif
        </section>
    </aside>
</div>
@endsection
