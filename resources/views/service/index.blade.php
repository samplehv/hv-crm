@extends('layouts.app')
@section('title', 'Service')
@section('content')
<div class="page-head"><div><h1>Service tickets</h1><div class="muted">Response targets: critical {{ config('crm.service.sla_hours.critical') }} h, high {{ config('crm.service.sla_hours.high') }} h, normal {{ config('crm.service.sla_hours.normal') }} h, low {{ config('crm.service.sla_hours.low') }} h.</div></div>
    <div class="actions"><a class="btn sm" href="{{ route('amc.index') }}">AMC contracts</a>@if ($canCreate)<a class="btn primary sm" href="{{ route('service.create') }}">+ New ticket</a>@endif</div></div>
<nav class="chips">
    @foreach (['open' => 'Open', 'overdue' => 'Overdue'.($overdue ? ' ('.$overdue.')' : ''), 'mine' => 'Assigned to me', 'done' => 'Resolved'] as $k => $l)
        <a class="chip" aria-current="{{ $view === $k ? 'true' : 'false' }}" href="{{ route('service.index', ['view' => $k, 'kind' => $kind]) }}">{{ $l }}</a>
    @endforeach
    <span class="subtle">|</span>
    @foreach (App\Models\ServiceTicket::KINDS as $k => $l)<a class="chip" aria-current="{{ $kind === $k ? 'true' : 'false' }}" href="{{ route('service.index', ['view' => $view, 'kind' => $kind === $k ? null : $k]) }}">{{ $l }}</a>@endforeach
</nav>
<div class="card flat mt"><div class="table-wrap"><table class="t cards">
    <thead><tr><th>Ticket</th><th>Client</th><th>Priority</th><th>Status</th><th>{{ $view === 'done' ? 'Resolved' : 'Due' }}</th><th>Assigned</th></tr></thead>
    <tbody>@forelse ($rows as $t)
        <tr><td><a href="{{ route('service.show', $t) }}"><strong>#{{ $t->id }} {{ $t->title }}</strong></a><div class="muted small">{{ App\Models\ServiceTicket::KINDS[$t->kind] }}@if ($t->contract) · AMC {{ $t->contract->contract_no ?: $t->contract->site }}@endif</div></td>
            <td data-l="Client">{{ $t->client?->name }}</td>
            <td data-l="Priority"><span class="badge {{ match ($t->priority) { 'critical' => 'bad', 'high' => 'warn', default => '' } }}">{{ App\Models\ServiceTicket::PRIORITY[$t->priority] }}</span></td>
            <td data-l="Status">{{ App\Models\ServiceTicket::STATUS[$t->status] }}</td>
            <td data-l="Due">@if ($view === 'done'){{ $t->resolved_at?->format('d M, g:i a') }}@else{{ $t->due_at?->format('d M, g:i a') }} @if ($t->isOverdue())<span class="badge bad">Overdue</span>@endif @endif</td>
            <td data-l="Assigned">{{ $t->assignee?->name ?? '—' }}</td></tr>
    @empty<tr><td colspan="6" class="empty">Nothing here.</td></tr>@endforelse</tbody>
</table></div></div>
{{ $rows->links() }}
@endsection
