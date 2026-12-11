@extends('layouts.app')
@section('title', 'Approvals')
@section('content')
<div class="page-head"><div><h1>Quotes and approvals</h1><div class="muted">A quote needs the director's approval when the discount is over {{ config('crm.approval.max_discount_pct') }}%, the total is over ₹50 lakh, or the margin is below {{ config('crm.approval.min_margin_pct') }}%.</div></div></div>
<section class="card">
    <div class="card-h"><h2>Waiting for approval</h2><span class="count {{ $pending->count() ? 'red' : '' }}">{{ $pending->count() }}</span></div>
    @if ($pending->isEmpty())<p class="empty">Nothing waiting.</p>@else
    <div class="table-wrap"><table class="t cards">
        <thead><tr><th>Project</th><th>Revision</th><th class="r">Total</th><th>Why</th><th>Requested by</th><th>Waiting</th><th></th></tr></thead>
        <tbody>@foreach ($pending as $q)
            <tr><td><a href="{{ route('projects.show', $q->project) }}">{{ $q->project->name }}</a><div class="small muted">{{ $q->project->client?->name }}</div></td>
                <td data-l="Revision">{{ $q->label() }}</td><td class="r num" data-l="Total">@moneyShort($q->totals()['total'])</td>
                <td data-l="Why">{{ implode('; ', $q->approvalReasons(auth()->user()->hasPerm('quotes.margin'))) }}</td><td data-l="By">{{ $q->creator?->name }}</td>
                <td data-l="Waiting">{{ $q->submitted_at?->diffForHumans(null, true) }}</td>
                <td><a class="btn sm {{ $canApprove ? 'primary' : '' }}" href="{{ route('quotes.show', $q) }}">{{ $canApprove ? 'Review' : 'Open' }}</a></td></tr>
        @endforeach</tbody></table></div>
    @endif
</section>
<section class="card mt">
    <div class="card-h"><h2>Recent decisions</h2></div>
    <ul class="list">@forelse ($recent as $q)
        <li><div class="main"><a class="t" href="{{ route('quotes.show', $q) }}">{{ $q->project->name }} · {{ $q->label() }}</a><span class="m">{{ $q->decider?->name }} · {{ $q->decided_at?->format('d M Y') }}@if ($q->decision_note) · {{ $q->decision_note }}@endif</span></div>
            <span class="badge {{ $q->status === 'approved' ? 'ok' : 'bad' }}">{{ ucfirst($q->status) }}</span></li>
    @empty<li class="empty">No decisions yet.</li>@endforelse</ul>
</section>
@endsection
