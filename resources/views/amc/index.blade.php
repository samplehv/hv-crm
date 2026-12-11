@extends('layouts.app')
@section('title', 'AMC contracts')
@section('content')
<div class="page-head"><div><h1>AMC contracts</h1><div class="muted">Active value @money($value). Renewal reminders at {{ implode(', ', array_filter(config('crm.service.amc_renewal_days'))) }} days before the end date.</div></div>
    <div class="actions"><a class="btn sm" href="{{ route('service.index') }}">Service tickets</a>@if ($canCreate)<a class="btn primary sm" href="{{ route('amc.create') }}">+ New AMC</a>@endif</div></div>
<nav class="chips">
    @foreach (['active' => 'Active', 'expiring' => 'Ending in 60 days', 'expired' => 'Expired', 'renewed' => 'Renewed', 'cancelled' => 'Cancelled'] as $k => $l)
        <a class="chip" aria-current="{{ $status === $k ? 'true' : 'false' }}" href="{{ route('amc.index', ['status' => $k]) }}">{{ $l }}</a>
    @endforeach
</nav>
<div class="card flat mt"><div class="table-wrap"><table class="t cards">
    <thead><tr><th>Site</th><th>Client</th><th>Type</th><th class="r">Value</th><th>Ends</th><th>Owner</th></tr></thead>
    <tbody>@forelse ($rows as $a)
        @php $d = $a->daysLeft(); @endphp
        <tr><td><a href="{{ route('amc.show', $a) }}"><strong>{{ $a->site }}</strong></a>@if ($a->contract_no)<span class="muted small"> · {{ $a->contract_no }}</span>@endif</td>
            <td data-l="Client">{{ $a->client?->name }}</td>
            <td data-l="Type">{{ $a->kind === 'comprehensive' ? 'Comprehensive' : 'Non-comprehensive' }}</td>
            <td class="r num" data-l="Value">@money($a->value)</td>
            <td data-l="Ends">@date($a->end_on) @if ($a->status === 'active')<span class="badge {{ $d < 0 ? 'bad' : ($d <= 15 ? 'bad' : ($d <= 60 ? 'warn' : '')) }}">{{ $d < 0 ? abs($d).' days ago' : 'in '.$d.' days' }}</span>@endif</td>
            <td data-l="Owner">{{ $a->owner?->name }}</td></tr>
    @empty<tr><td colspan="6" class="empty">No contracts here.</td></tr>@endforelse</tbody>
</table></div></div>
{{ $rows->links() }}
@endsection
