@extends('layouts.app')
@section('title', $a->exists ? 'Edit AMC' : 'New AMC')
@section('content')
<div class="page-head"><h1>{{ $a->exists ? 'Edit AMC' : 'New AMC contract' }}</h1></div>
<form method="post" action="{{ $a->exists ? route('amc.update', $a) : route('amc.store') }}" class="card" novalidate>@csrf @if ($a->exists) @method('put') @endif
    <div class="fgrid">
        <div class="field"><label for="client_id">Client <span class="req">*</span></label><select id="client_id" name="client_id" required><option value="">Choose…</option>@foreach ($clients as $c)<option value="{{ $c->id }}" @selected((int) old('client_id', $a->client_id) === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="field"><label for="project_id">Won project (optional)</label><select id="project_id" name="project_id"><option value="">None</option>@foreach ($projects as $p)<option value="{{ $p->id }}" @selected((int) old('project_id', $a->project_id) === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
        <div class="field wide"><label for="site">Site <span class="req">*</span></label><input id="site" name="site" value="{{ old('site', $a->site) }}" maxlength="200" required placeholder="e.g. AIIMS OPD block, Ansari Nagar"></div>
        <div class="field wide"><label for="equipment">Equipment covered</label><input id="equipment" name="equipment" value="{{ old('equipment', $a->equipment) }}" maxlength="500" placeholder="e.g. 2 × 300 TR screw chillers, 14 AHUs"></div>
        <div class="field"><label for="contract_no">Contract / PO no.</label><input id="contract_no" name="contract_no" value="{{ old('contract_no', $a->contract_no) }}" maxlength="60"></div>
        <div class="field"><label for="kind">Type</label><select id="kind" name="kind">@foreach (App\Models\AmcContract::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind', $a->kind) === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="start_on">Start <span class="req">*</span></label><input id="start_on" type="date" name="start_on" value="{{ old('start_on', $a->start_on?->format('Y-m-d')) }}" required></div>
        <div class="field"><label for="end_on">End <span class="req">*</span></label><input id="end_on" type="date" name="end_on" value="{{ old('end_on', $a->end_on?->format('Y-m-d')) }}" required></div>
        <div class="field"><label for="value">Value (₹, before GST) <span class="req">*</span></label><input id="value" name="value" value="{{ old('value', $a->value) }}" inputmode="numeric" required placeholder="2.4 L"></div>
        <div class="field"><label for="visits_per_year">PM visits per year</label><input id="visits_per_year" name="visits_per_year" value="{{ old('visits_per_year', $a->visits_per_year) }}" inputmode="numeric"></div>
        @if ($a->exists)<div class="field"><label for="status">Status</label><select id="status" name="status" @disabled($a->status === 'renewed')>@foreach (['active' => 'Active', 'expired' => 'Expired', 'cancelled' => 'Cancelled'] as $k => $l)<option value="{{ $k }}" @selected(old('status', $a->status) === $k)>{{ $l }}</option>@endforeach</select>@if ($a->status === 'renewed')<input type="hidden" name="status" value="expired"><div class="help">Renewed contracts stay as they are.</div>@endif</div>@endif
        <div class="field wide"><label for="notes">Notes</label><textarea id="notes" name="notes" maxlength="2000">{{ old('notes', $a->notes) }}</textarea></div>
    </div>
    <div class="formbar"><a class="btn" href="{{ $a->exists ? route('amc.show', $a) : route('amc.index') }}">Cancel</a><button class="btn primary" type="submit">Save</button></div>
</form>
@endsection
