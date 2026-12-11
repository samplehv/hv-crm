@extends('layouts.app')
@section('title', $c->exists ? 'Edit client' : 'New client')
@section('content')
<div class="page-head"><h1>{{ $c->exists ? 'Edit '.$c->name : 'New '.strtolower(App\Models\Client::TYPES[$c->type] ?? 'client') }}</h1></div>
<form method="post" action="{{ $c->exists ? route('clients.update', $c) : route('clients.store') }}" class="card" novalidate>@csrf @if ($c->exists) @method('put') @endif
    <div class="fgrid">
        <div class="field wide"><label for="name">Name <span class="req">*</span></label><input id="name" name="name" value="{{ old('name', $c->name) }}" maxlength="160" required></div>
        <div class="field"><label for="type">Type</label><select id="type" name="type">@foreach (App\Models\Client::TYPES as $k => $l)<option value="{{ $k }}" @selected(old('type', $c->type) === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="sector">Sector</label><select id="sector" name="sector"><option value="">Choose…</option>@foreach (config('crm.sectors') as $s)<option @selected(old('sector', $c->sector) === $s)>{{ $s }}</option>@endforeach</select></div>
        <div class="field"><label for="city">City</label><input id="city" name="city" value="{{ old('city', $c->city) }}" maxlength="80"></div>
        <div class="field"><label for="gstin">GSTIN</label><input id="gstin" name="gstin" value="{{ old('gstin', $c->gstin) }}" maxlength="15" autocapitalize="characters"></div>
        <div class="field wide"><label for="address">Address</label><input id="address" name="address" value="{{ old('address', $c->address) }}" maxlength="300"></div>
    </div>
    @include('partials.duplicates', ['what' => 'This is a different client, save anyway'])
    <div class="formbar"><a class="btn" href="{{ $c->exists ? route('clients.show', $c) : route('clients.index') }}">Cancel</a><button class="btn primary" type="submit">Save</button></div>
</form>
@endsection
