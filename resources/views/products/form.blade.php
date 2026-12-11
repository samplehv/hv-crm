@extends('layouts.app')
@section('title', $p->exists ? 'Edit item' : 'New price list item')
@section('content')
<div class="page-head"><h1>{{ $p->exists ? 'Edit '.$p->name : 'New price list item' }}</h1></div>
<form method="post" action="{{ $p->exists ? route('products.update', $p) : route('products.store') }}" class="card" novalidate>@csrf @if ($p->exists) @method('put') @endif
    <div class="fgrid">
        <div class="field wide"><label for="name">Item description <span class="req">*</span></label><input id="name" name="name" value="{{ old('name', $p->name) }}" maxlength="300" required></div>
        <div class="field"><label for="make">Make / model</label><input id="make" name="make" value="{{ old('make', $p->make) }}" maxlength="80"></div>
        <div class="field"><label for="code">Item code</label><input id="code" name="code" value="{{ old('code', $p->code) }}" maxlength="40"></div>
        <div class="field"><label for="section">Section</label><select id="section" name="section">@foreach (config('crm.quote_sections') as $s)<option @selected(old('section', $p->section) === $s)>{{ $s }}</option>@endforeach</select></div>
        <div class="field"><label for="unit">Unit</label><select id="unit" name="unit">@foreach (config('crm.units') as $s)<option @selected(old('unit', $p->unit) === $s)>{{ $s }}</option>@endforeach</select></div>
        <div class="field"><label for="hsn">HSN / SAC</label><input id="hsn" name="hsn" value="{{ old('hsn', $p->hsn) }}" maxlength="8" inputmode="numeric"></div>
        <div class="field"><label for="gst_pct">GST %</label><select id="gst_pct" name="gst_pct">@foreach (config('crm.gst_rates') as $g)<option value="{{ $g }}" @selected((int) old('gst_pct', $p->gst_pct) === $g)>{{ $g }}</option>@endforeach</select></div>
        <div class="field"><label for="rate">Rate (₹, before GST) <span class="req">*</span></label><input id="rate" name="rate" value="{{ old('rate', $p->rate) }}" inputmode="numeric" required></div>
        @if ($canSeeCost)<div class="field"><label for="cost">Cost (₹)</label><input id="cost" name="cost" value="{{ old('cost', $p->exists ? $p->cost : '') }}" inputmode="numeric"><div class="help">Only people who can see margin see this.</div></div>@endif
        <div class="field"><span class="label">Status</span><label class="check"><input type="checkbox" name="active" value="1" @checked(old('active', $p->active))> Show in quotes</label></div>
    </div>
    <div class="formbar"><a class="btn" href="{{ route('products.index') }}">Cancel</a><button class="btn primary" type="submit">Save</button></div>
</form>
@endsection
