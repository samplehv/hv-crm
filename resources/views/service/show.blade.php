@extends('layouts.app')
@section('title', 'Ticket #'.$t->id)
@section('content')
<div class="page-head">
    <div><div class="eyebrow"><a href="{{ route('service.index') }}">Service tickets</a></div><h1>#{{ $t->id }} {{ $t->title }}</h1>
        <span class="badge {{ match ($t->priority) { 'critical' => 'bad', 'high' => 'warn', default => '' } }}">{{ App\Models\ServiceTicket::PRIORITY[$t->priority] }}</span>
        <span class="badge {{ $t->isOpen() ? 'brand' : 'ok' }}">{{ App\Models\ServiceTicket::STATUS[$t->status] }}</span>
        @if ($t->isOverdue())<span class="badge bad">Overdue</span>@endif</div>
    <div class="actions">@if ($canEdit)<a class="btn sm" href="{{ route('service.edit', $t) }}">Edit</a>@endif</div>
</div>
<div class="grid g2">
    <section class="card"><div class="card-h"><h2>Details</h2></div>
        <dl class="kv">
            <dt>Type</dt><dd>{{ App\Models\ServiceTicket::KINDS[$t->kind] }}</dd>
            <dt>Client</dt><dd><a href="{{ route('clients.show', $t->client) }}">{{ $t->client->name }}</a></dd>
            <dt>AMC</dt><dd>@if ($t->contract)<a href="{{ route('amc.show', $t->contract) }}">{{ $t->contract->label() }}</a>@else No AMC (chargeable) @endif</dd>
            <dt>Opened</dt><dd>{{ $t->created_at->format('d M Y, g:i a') }} by {{ $t->owner?->name }}</dd>
            <dt>Respond by</dt><dd>{{ $t->due_at?->format('d M Y, g:i a') ?? '—' }}</dd>
            <dt>Assigned to</dt><dd>{{ $t->assignee?->name ?? 'Unassigned' }}</dd>
            @if ($t->resolved_at)<dt>Resolved</dt><dd>{{ $t->resolved_at->format('d M Y, g:i a') }}</dd>@endif
        </dl>
        @if ($t->description)<p class="body mt">{{ $t->description }}</p>@endif
        @if ($t->resolution)<div class="sect-label">What was done</div><p class="body">{{ $t->resolution }}</p>@endif
    </section>
    @if ($canEdit)
    <section class="card"><div class="card-h"><h2>Update</h2></div>
        <form method="post" action="{{ route('service.status', $t) }}">@csrf
            <div class="fgrid">
                <div class="field"><label for="status">Status</label><select id="status" name="status">@foreach (App\Models\ServiceTicket::STATUS as $k => $l)<option value="{{ $k }}" @selected($t->status === $k)>{{ $l }}</option>@endforeach</select></div>
                <div class="field"><label for="assigned_to">Assigned to</label><select id="assigned_to" name="assigned_to"><option value="">No change</option>@foreach ($people as $p)<option value="{{ $p->id }}" @selected($t->assigned_to === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
                <div class="field wide"><label for="resolution">What was done (needed to resolve or close)</label><textarea id="resolution" name="resolution" maxlength="2000">{{ old('resolution', $t->resolution) }}</textarea></div>
            </div>
            <div class="formbar"><button class="btn primary" type="submit">Save update</button></div>
        </form>
    </section>
    @endif
</div>
@endsection
