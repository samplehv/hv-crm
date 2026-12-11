@extends('layouts.app')
@section('title', 'Log a call or visit')
@section('content')
<div class="page-head"><div><h1>{{ $type === 'site_visit' ? 'Site check-in' : 'Log a call or visit' }}</h1><div class="muted">Pick the project, tap the type, save. Your location and photos are added only for site visits.</div></div></div>
<div class="card mt"><div class="body">
@if ($projects->isEmpty())
    <p class="empty">No open projects you can update.</p>
@else
    <details open @if ($type === 'site_visit') data-geo-auto @endif class="plain">
        <summary class="sr-only">Form</summary>
        @include('projects.partials.log-form', ['action' => route('log.store'), 'preset' => $type, 'fid' => 'quick', 'projects' => $projects])
    </details>
@endif
</div></div>
@endsection
