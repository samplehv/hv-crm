@extends('layouts.app')
@section('title', 'Data requests')
@section('content')
@include('admin.nav')
<div class="page-head"><div><h1>Data requests</h1><div class="muted">Requests from people to see, correct or erase their data, or to withdraw consent (DPDP Act). To erase, open the contact and use “Erase personal data”. For an access request, “Export data” downloads everything held about the person.</div></div></div>
<div class="split">
    <div class="card flat"><div class="table-wrap"><table class="t cards">
        <thead><tr><th>Type</th><th>Contact</th><th>Due</th><th>Status</th><th></th></tr></thead>
        <tbody>@forelse ($rows as $r)
            <tr><td>{{ App\Models\DataRequest::KINDS[$r->kind] }}</td><td data-l="Contact">@if ($r->contact && ! $r->contact->erased_at)<a href="{{ route('contacts.show', $r->contact) }}">{{ $r->contact->name }}</a>@else{{ $r->contact?->name ?? '—' }}@endif<div class="small muted">{{ $r->note }}</div></td>
                <td data-l="Due">@date($r->due_on)</td><td><span class="badge {{ $r->status === 'closed' ? 'ok' : ($r->due_on->lt(today()) ? 'bad' : 'warn') }}">{{ ucfirst($r->status) }}</span></td>
                <td>@if ($r->contact && ! $r->contact->erased_at && $r->kind === 'access' && $r->status !== 'closed')<form method="post" action="{{ route('admin.data.export', $r->contact) }}">@csrf<button class="btn sm" type="submit">Export data</button></form>@endif @if ($r->status !== 'closed')<form method="post" action="{{ route('admin.data.close', $r) }}">@csrf<button class="btn sm" type="submit">Close</button></form>@endif</td></tr>
        @empty<tr><td colspan="5" class="empty">No requests.</td></tr>@endforelse</tbody></table></div></div>
    <form method="post" action="{{ route('admin.data.store') }}" class="card">@csrf
        <div class="card-h"><h2>Log a request</h2></div>
        <div class="field"><label for="dk">Type</label><select id="dk" name="kind">@foreach (App\Models\DataRequest::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="dc">Contact</label><select id="dc" name="contact_id"><option value="">Not in the CRM</option>@foreach ($contacts as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div class="field"><label for="dn">Note</label><input id="dn" name="note" maxlength="500"></div>
        <button class="btn primary" type="submit">Log</button>
    </form>
</div>
@endsection
