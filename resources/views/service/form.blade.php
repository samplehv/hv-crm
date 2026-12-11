@extends('layouts.app')
@section('title', $t->exists ? 'Edit ticket' : 'New service ticket')
@section('content')
<div class="page-head"><h1>{{ $t->exists ? 'Edit ticket #'.$t->id : 'New service ticket' }}</h1></div>
<form method="post" action="{{ $t->exists ? route('service.update', $t) : route('service.store') }}" class="card" novalidate>@csrf @if ($t->exists) @method('put') @endif
    <div class="fgrid">
        <div class="field"><label for="kind">Type</label><select id="kind" name="kind">@foreach (App\Models\ServiceTicket::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind', $t->kind) === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="priority">Priority</label><select id="priority" name="priority">@foreach (App\Models\ServiceTicket::PRIORITY as $k => $l)<option value="{{ $k }}" @selected(old('priority', $t->priority) === $k)>{{ $l }} · respond in {{ config('crm.service.sla_hours.'.$k) }} h</option>@endforeach</select></div>
        <div class="field"><label for="client_id">Client <span class="req">*</span></label><select id="client_id" name="client_id" required><option value="">Choose…</option>@foreach ($clients as $c)<option value="{{ $c->id }}" @selected((int) old('client_id', $t->client_id) === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="field"><label for="amc_contract_id">AMC (optional)</label><select id="amc_contract_id" name="amc_contract_id"><option value="">No AMC / chargeable</option>@foreach ($contracts as $a)<option value="{{ $a->id }}" @selected((int) old('amc_contract_id', $t->amc_contract_id) === $a->id)>{{ $a->client?->name }} · {{ $a->site }}</option>@endforeach</select></div>
        <div class="field wide"><label for="title">What's the problem? <span class="req">*</span></label><input id="title" name="title" value="{{ old('title', $t->title) }}" maxlength="200" required placeholder="e.g. Chiller 2 tripping on high pressure"></div>
        <div class="field wide"><label for="description">Details</label><textarea id="description" name="description" maxlength="4000">{{ old('description', $t->description) }}</textarea><div class="help">Equipment, location, error codes. No personal details beyond the site contact.</div></div>
        <div class="field"><label for="assigned_to">Assign to</label><select id="assigned_to" name="assigned_to"><option value="">Unassigned</option>@foreach ($people as $p)<option value="{{ $p->id }}" @selected((int) old('assigned_to', $t->assigned_to) === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
    </div>
    <div class="formbar"><a class="btn" href="{{ $t->exists ? route('service.show', $t) : route('service.index') }}">Cancel</a><button class="btn primary" type="submit">Save</button></div>
</form>
@endsection
