@extends('layouts.app')
@section('title', 'EMD and PBG')
@section('content')
<div class="page-head"><div><h1>EMD and PBG</h1><div class="muted">Alerts at 30, 15 and 7 days before a refund is due or a guarantee expires.</div></div></div>
<nav class="chips">
    @foreach (['EMD', 'PBG'] as $k)<a class="chip" aria-current="{{ $kind === $k ? 'true' : 'false' }}" href="{{ route('guarantees.index', ['kind' => $k, 'status' => $status]) }}">{{ $k }}</a>@endforeach
    <span class="subtle">|</span>
    @foreach (App\Models\Guarantee::STATUS as $k => $l)<a class="chip" aria-current="{{ $status === $k ? 'true' : 'false' }}" href="{{ route('guarantees.index', ['kind' => $kind, 'status' => $k]) }}">{{ $l }}</a>@endforeach
</nav>
<div class="card flat mt"><div class="table-wrap"><table class="t cards">
    <thead><tr><th>Project</th><th>Client</th><th class="r">Amount</th><th>Mode</th><th>Bank / number</th><th>{{ $kind === 'EMD' ? 'Refund due' : 'Expires' }}</th><th>Owner</th></tr></thead>
    <tbody>@forelse ($rows as $g)
        @php $d = $g->daysLeft(); @endphp
        <tr><td><a href="{{ route('projects.show', [$g->project, 'tab' => 'tender']) }}"><strong>{{ $g->project->name }}</strong></a></td>
            <td data-l="Client">{{ $g->project->client?->name }}</td><td class="r num" data-l="Amount">@money($g->amount)</td><td data-l="Mode">{{ $g->mode ?? '—' }}</td>
            <td data-l="Bank">{{ $g->bank }} {{ $g->number }}</td>
            <td data-l="Due">@date($g->due_on) @if ($d !== null && $status === 'active')<span class="badge {{ $d <= 7 ? 'bad' : ($d <= 15 ? 'warn' : ($d <= 30 ? 'brand' : '')) }}">{{ $d < 0 ? abs($d).' days overdue' : 'in '.$d.' days' }}</span>@endif</td>
            <td data-l="Owner">{{ $g->project->owner?->name }}</td></tr>
    @empty<tr><td colspan="7" class="empty">Nothing here.</td></tr>@endforelse</tbody>
</table></div></div>
@endsection
