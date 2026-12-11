@extends('layouts.app')
@section('title', 'Alerts')
@section('content')
<div class="page-head"><div><h1>Alerts</h1><div class="muted">Bids due, EMD and PBG dates, quiet projects and overdue tasks. A summary is emailed each morning at {{ config('crm.alerts.summary_time') }}.</div></div>
    <div class="actions">@if ($alerts->whereNull('read_at')->isNotEmpty())<form method="post" action="{{ route('alerts.readAll') }}">@csrf<button class="btn sm" type="submit">Mark all read</button></form>@endif</div></div>
<div class="card mt"><ul class="list">
    @forelse ($alerts as $a)
        <li class="{{ $a->read_at ? 'is-read' : '' }}">
            <span class="dot-{{ $a->urgent ? 'bad' : ($a->read_at ? 'none' : 'brand') }}" aria-hidden="true"></span>
            <div class="main"><form method="post" action="{{ route('alerts.open', $a) }}">@csrf<button class="linkish t" type="submit">{{ $a->title }}</button></form>
                <span class="m">{{ $a->detail }} · {{ $a->created_at->format('d M, g:i a') }}</span></div>
            @if ($a->urgent && ! $a->read_at)<span class="badge bad">Urgent</span>@endif
        </li>
    @empty<li class="empty">No alerts. You're all caught up.</li>@endforelse
</ul></div>
@endsection
