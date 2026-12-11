@extends('layouts.app')
@section('title', 'Import from Excel')
@section('content')
<div class="page-head"><div><h1>Import from Excel</h1><div class="muted">Bring in existing clients, contacts and projects. You'll see a preview first; nothing is saved until you confirm.</div></div>
    <div class="actions"><a class="btn sm" href="{{ route('import.template') }}">Download template</a></div></div>
<div class="card mt"><div class="body">
<form method="post" action="{{ route('import.preview') }}" enctype="multipart/form-data">@csrf
    <div class="field"><label for="i-file">Excel (.xlsx) or CSV file, up to {{ config('crm.import.max_rows') }} rows</label><input id="i-file" type="file" name="file" required accept=".xlsx,.csv"></div>
    @error('file')<p class="err">{{ $message }}</p>@enderror
    <button class="btn primary" type="submit">Preview</button>
</form>
<h2 class="sect-label mt">Columns</h2>
<p class="muted">The first row must hold these headers (any order; only <strong>Client</strong> is required): {{ implode(', ', $columns) }}.</p>
<ul class="muted">
    <li>An existing client (same name) or contact (same phone or email) is reused, not duplicated.</li>
    <li>A project with the same name for the same client is skipped.</li>
    <li>Owner email: the person who will own the project. Left empty, you own it.</li>
    <li>Dates as DD-MM-YYYY. Values like 1,25,000 or 12.5 L or 1.2 Cr.</li>
    <li>Imported contacts are recorded with source "Imported (HV records)" and today's date, for DPDP.</li>
</ul>
</div></div>
@endsection
