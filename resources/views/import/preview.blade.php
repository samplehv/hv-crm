@extends('layouts.app')
@section('title', 'Import preview')
@section('content')
@php $c = $result['counts']; @endphp
<div class="page-head"><div><h1>Preview: {{ $name }}</h1><div class="muted">{{ $total }} rows read. Nothing has been saved yet.</div></div></div>
<div class="card mt"><div class="body">
    <p><strong>{{ $c['projects_new'] }}</strong> new projects · <strong>{{ $c['clients_new'] }}</strong> new clients ({{ $c['clients_merged'] }} existing) · <strong>{{ $c['contacts_new'] }}</strong> new contacts ({{ $c['contacts_merged'] }} existing) · {{ $c['projects_skipped'] }} projects already there · <strong>{{ $c['errors'] }}</strong> rows with errors (these are skipped)</p>
    <div class="row-actions">
        <form method="post" action="{{ route('import.commit') }}">@csrf<button class="btn primary" type="submit">Import now</button></form>
        <form method="post" action="{{ route('import.cancel') }}">@csrf<button class="btn" type="submit">Cancel</button></form>
    </div>
</div></div>
<div class="card flat mt"><div class="table-wrap"><table class="t cards">
    <thead><tr><th class="r">Row</th><th>Client</th><th>Result</th></tr></thead>
    <tbody>@foreach (array_slice($result['rows'], 0, 300) as $r)
        <tr><td class="r num" data-l="Row">{{ $r['n'] }}</td><td data-l="Client">{{ $r['client'] }}</td>
            <td data-l="Result">@if ($r['errors'])<span class="badge bad">Skipped</span> {{ implode('; ', $r['errors']) }}@else{{ implode(', ', $r['notes']) }}@endif</td></tr>
    @endforeach</tbody>
</table></div></div>
@endsection
