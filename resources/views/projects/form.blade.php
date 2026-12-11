@extends('layouts.app')
@section('title', $p->exists ? 'Edit project' : 'New project')
@section('content')
@php $tender = old('pipeline', $p->pipeline) === 'tender'; $d = fn ($f) => old($f, optional($p->{$f})->format('Y-m-d')); @endphp
<div class="page-head"><div><div class="eyebrow">{{ $tender ? 'Tender' : 'Direct' }} project</div><h1>{{ $p->exists ? 'Edit project' : 'New project' }}</h1></div></div>

<form method="post" action="{{ $p->exists ? route('projects.update', $p) : route('projects.store') }}" class="card" novalidate>
    @csrf @if ($p->exists) @method('put') @endif
    <fieldset><legend>Basic</legend>
    <div class="fgrid">
        <div class="field wide"><label for="name">Project name <span class="req" aria-hidden="true">*</span></label>
            <input id="name" name="name" value="{{ old('name', $p->name) }}" required maxlength="200" placeholder="e.g. AIIMS Jhajjar – OPD block VRF" class="{{ $errors->has('name') ? 'invalid' : '' }}"></div>
        <div class="field"><label for="pipeline">Pipeline</label>
            <select id="pipeline" name="pipeline" @disabled($p->exists && $p->stage !== 'enquiry')>
                @foreach (config('crm.pipelines') as $k => $pl)<option value="{{ $k }}" @selected(old('pipeline', $p->pipeline) === $k)>{{ $pl['label'] }}</option>@endforeach
            </select>
            @if ($p->exists && $p->stage !== 'enquiry')<input type="hidden" name="pipeline" value="{{ $p->pipeline }}"><div class="help">Can only change at Enquiry.</div>@endif
        </div>
        <div class="field"><label for="client_id">Client <span class="req" aria-hidden="true">*</span></label>
            <select id="client_id" name="client_id" required class="{{ $errors->has('client_id') ? 'invalid' : '' }}"><option value="">Choose…</option>
                @foreach ($clients as $c)<option value="{{ $c->id }}" @selected((int) old('client_id', $p->client_id) === $c->id)>{{ $c->name }}</option>@endforeach
            </select><div class="help">Not listed? <a href="{{ route('clients.create') }}">Add a client</a> first.</div></div>
        <div class="field"><label for="contact_id">Main contact</label>
            <select id="contact_id" name="contact_id"><option value="">None</option>
                @foreach ($contacts as $c)<option value="{{ $c->id }}" @selected((int) old('contact_id', $p->contact_id) === $c->id)>{{ $c->name }}{{ $c->client ? ' · '.$c->client->name : '' }}</option>@endforeach
            </select></div>
        <div class="field"><label for="consultant_id">Consultant / architect</label>
            <select id="consultant_id" name="consultant_id"><option value="">None</option>
                @foreach ($consultants as $c)<option value="{{ $c->id }}" @selected((int) old('consultant_id', $p->consultant_id) === $c->id)>{{ $c->name }}</option>@endforeach
            </select></div>
        <div class="field"><label for="source">Source</label>
            <select id="source" name="source"><option value="">Choose…</option>
                @foreach (config('crm.sources') as $s)<option @selected(old('source', $p->source) === $s)>{{ $s }}</option>@endforeach</select></div>
        <div class="field"><label for="requirement_type">Requirement</label>
            <select id="requirement_type" name="requirement_type"><option value="">Choose…</option>
                @foreach (config('crm.requirement_types') as $s)<option @selected(old('requirement_type', $p->requirement_type) === $s)>{{ $s }}</option>@endforeach</select></div>
        <div class="field"><label for="value">Estimated value (₹)</label>
            <input id="value" name="value" inputmode="numeric" data-money value="{{ old('value', $p->value) }}" placeholder="e.g. 1,25,00,000"></div>
        <div class="field"><label for="expected_close">Expected close</label><input id="expected_close" type="date" name="expected_close" value="{{ $d('expected_close') }}"></div>
        <div class="field"><label for="forecast_override">Forecast</label><select id="forecast_override" name="forecast_override"><option value="">Auto, from the stage</option>@foreach (config('crm.forecast_categories') as $fc)<option @selected(old('forecast_override', $p->forecast_override) === $fc)>{{ $fc }}</option>@endforeach</select>
            <div class="help">Commit = you're confident it closes by the date. Best case = it could.</div></div>
        @if ($canReassign)
        <div class="field"><label for="owner_id">Owner</label>
            <select id="owner_id" name="owner_id">
                @foreach ($assignable as $a)<option value="{{ $a->id }}" @selected((int) old('owner_id', $p->owner_id ?? auth()->id()) === $a->id)>{{ $a->name }} · {{ $a->roleLabel() }}</option>@endforeach
            </select></div>
        @if ($autoBranches->isNotEmpty())
        <div class="field"><label for="auto_branch">Or auto-assign</label>
            <select id="auto_branch" name="auto_branch"><option value="">No, use the owner above</option>
                @foreach ($autoBranches as $b)<option value="{{ $b->id }}" @selected((int) old('auto_branch') === $b->id)>Next in turn at {{ $b->name }}</option>@endforeach
            </select><div class="help">Round-robin among the branch's sales engineers.</div></div>
        @endif
        @endif
    </div></fieldset>

    @if ($tender)
    <fieldset><legend>Tender</legend>
    <div class="fgrid three">
        <div class="field"><label for="tender_portal">Portal</label>
            <select id="tender_portal" name="tender_portal"><option value="">Choose…</option>
                @foreach (config('crm.portals') as $s)<option @selected(old('tender_portal', $p->tender_portal) === $s)>{{ $s }}</option>@endforeach</select></div>
        <div class="field"><label for="tender_ref">Tender ID or client reference</label><input id="tender_ref" name="tender_ref" value="{{ old('tender_ref', $p->tender_ref) }}" maxlength="80"></div>
        <div class="field"><label class="label">Go / no-go</label><label class="check"><input type="checkbox" name="go_decision" value="1" @checked(old('go_decision', $p->go_decision))> We will bid</label></div>
        <div class="field"><label for="prebid_date">Pre-bid meeting</label><input id="prebid_date" type="date" name="prebid_date" value="{{ $d('prebid_date') }}"></div>
        <div class="field"><label for="bid_due">Bid due</label><input id="bid_due" type="date" name="bid_due" value="{{ $d('bid_due') }}"></div>
        <div class="field"><label for="bid_submitted_on">Bid submitted on</label><input id="bid_submitted_on" type="date" name="bid_submitted_on" value="{{ $d('bid_submitted_on') }}"></div>
    </div></fieldset>
    @endif

    @if ($p->exists)
    <fieldset><legend>Survey and results</legend>
    <div class="fgrid three">
        <div class="field"><label for="survey_date">Survey date</label><input id="survey_date" type="date" name="survey_date" value="{{ $d('survey_date') }}"></div>
        <div class="field"><label for="survey_engineer_id">Survey engineer</label>
            <select id="survey_engineer_id" name="survey_engineer_id"><option value="">None</option>
                @foreach ($assignable as $a)<option value="{{ $a->id }}" @selected((int) old('survey_engineer_id', $p->survey_engineer_id) === $a->id)>{{ $a->name }}</option>@endforeach</select></div>
        @if ($tender)
        <div class="field"><label for="technical_result">Technical bid result</label>
            <select id="technical_result" name="technical_result"><option value="">Not out yet</option>
                @foreach (config('crm.technical_results') as $k => $s)<option value="{{ $k }}" @selected(old('technical_result', $p->technical_result) === $k)>{{ $s }}</option>@endforeach</select></div>
        <div class="field"><label for="l1_position">L1 / L2 position</label>
            <select id="l1_position" name="l1_position"><option value="">Not opened</option>
                @foreach (config('crm.l1_positions') as $s)<option @selected(old('l1_position', $p->l1_position) === $s)>{{ $s }}</option>@endforeach</select></div>
        <div class="field wide"><label for="clarifications">Clarifications</label><textarea id="clarifications" name="clarifications" maxlength="2000">{{ old('clarifications', $p->clarifications) }}</textarea></div>
        @endif
        <div class="field"><label for="final_value">Final value (₹)</label><input id="final_value" name="final_value" inputmode="numeric" data-money value="{{ old('final_value', $p->final_value) }}"></div>
        <div class="field"><label for="loa_number">LOA number</label><input id="loa_number" name="loa_number" value="{{ old('loa_number', $p->loa_number) }}" maxlength="80"></div>
        <div class="field"><label for="loa_date">LOA date</label><input id="loa_date" type="date" name="loa_date" value="{{ $d('loa_date') }}"></div>
        <div class="field"><label for="po_number">Work order / PO number</label><input id="po_number" name="po_number" value="{{ old('po_number', $p->po_number) }}" maxlength="80"></div>
        <div class="field"><label class="label">Handover</label><label class="check"><input type="checkbox" name="handover_done" value="1" @checked(old('handover_done', $p->handover_done))> Handed over to projects team</label></div>
    </div></fieldset>
    @endif

    <div class="formbar">
        <a class="btn" href="{{ $p->exists ? route('projects.show', $p) : route('projects.index') }}">Cancel</a>
        <button class="btn primary" type="submit">Save</button>
    </div>
</form>
@endsection
