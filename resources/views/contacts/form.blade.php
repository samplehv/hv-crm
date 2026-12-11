@extends('layouts.app')
@section('title', $c->exists ? 'Edit contact' : 'New contact')
@section('content')
<div class="page-head"><h1>{{ $c->exists ? 'Edit '.$c->name : 'New contact' }}</h1></div>
<form method="post" action="{{ $c->exists ? route('contacts.update', $c) : route('contacts.store') }}" class="card" novalidate>@csrf @if ($c->exists) @method('put') @endif
    <div class="fgrid">
        <div class="field"><label for="name">Name <span class="req">*</span></label><input id="name" name="name" value="{{ old('name', $c->name) }}" maxlength="120" required autocomplete="off"></div>
        <div class="field"><label for="designation">Designation</label><input id="designation" name="designation" value="{{ old('designation', $c->designation) }}" maxlength="120" placeholder="e.g. Executive Engineer (E&M)"></div>
        <div class="field"><label for="client_id">Client</label><select id="client_id" name="client_id"><option value="">None</option>@foreach ($clients as $cl)<option value="{{ $cl->id }}" @selected((int) old('client_id', $c->client_id) === $cl->id)>{{ $cl->name }}</option>@endforeach</select></div>
        <div class="field"><label for="phone">Mobile</label><input id="phone" type="tel" name="phone" value="{{ old('phone', $c->phone) }}" maxlength="20" placeholder="98112 34567"></div>
        <div class="field"><label for="email">Work email</label><input id="email" type="email" name="email" value="{{ old('email', $c->email) }}" maxlength="190"></div>
    </div>
    <fieldset><legend>Where this came from (privacy law)</legend>
    <div class="fgrid">
        <div class="field"><label for="source">Source <span class="req">*</span></label><select id="source" name="source" required><option value="">Choose…</option>@foreach (config('crm.contact_sources') as $s)<option @selected(old('source', $c->source) === $s)>{{ $s }}</option>@endforeach</select></div>
        <div class="field"><label for="collected_on">Collected on</label><input id="collected_on" type="date" name="collected_on" value="{{ old('collected_on', optional($c->collected_on)->format('Y-m-d')) }}"></div>
        <div class="field wide"><label for="purpose">Purpose</label><input id="purpose" name="purpose" value="{{ old('purpose', $c->purpose ?? 'Sales follow-up for HVAC projects') }}" maxlength="160"><div class="help">Only collect work details. Don't store Aadhaar, PAN or bank details here.</div></div>
    </div></fieldset>
    @include('partials.duplicates', ['what' => 'This is a different person, save anyway'])
    <div class="formbar"><a class="btn" href="{{ $c->exists ? route('contacts.show', $c) : route('contacts.index') }}">Cancel</a><button class="btn primary" type="submit">Save</button></div>
</form>
@endsection
