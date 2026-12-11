@extends('layouts.app')
@section('title', 'Audit log')
@section('content')
@include('admin.nav')
<div class="page-head"><div><h1>Audit log</h1><div class="muted">Read-only. Every sign-in, failed sign-in, export, deletion, role change and share is recorded.</div></div></div>
@if ($broken)<div class="alert" role="alert">The audit chain is broken at entry #{{ $broken }}. Someone changed the log outside the app. Tell mmb straight away.</div>
@else<div class="flash">Chain check passed: no entry has been changed or removed.</div>@endif
<form method="get" class="mt"><label class="sr-only" for="af">Filter</label>
    <select id="af" name="action" data-autosubmit><option value="">All actions</option>@foreach (['auth' => 'Sign-ins', 'export' => 'Exports', 'project' => 'Projects', 'quote' => 'Quotes', 'contact' => 'Contacts', 'user' => 'Users', 'roles' => 'Roles'] as $k => $l)<option value="{{ $k }}" @selected(($f['action'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></form>
<div class="card flat mt"><div class="table-wrap"><table class="t cards">
    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Details</th></tr></thead>
    <tbody>@foreach ($logs as $l)
        <tr><td class="num">{{ $l->created_at->format('d M Y, g:i a') }}</td><td data-l="Who">{{ $l->user?->name ?? '—' }}</td><td data-l="Action"><code>{{ $l->action }}</code></td>
            <td data-l="Record">{{ $l->subject_type ? $l->subject_type.' #'.$l->subject_id : '—' }}</td>
            <td data-l="Details" class="small muted">{{ $l->meta ? Str::limit(json_encode($l->meta, JSON_UNESCAPED_UNICODE), 140) : '' }}</td></tr>
    @endforeach</tbody></table></div></div>
@include('partials.pagination', ['paginator' => $logs])
@endsection
