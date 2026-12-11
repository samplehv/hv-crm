<!DOCTYPE html>
<html lang="en-IN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Monthly sales report {{ $from->format('F Y') }} · HV CRM</title><link rel="stylesheet" href="{{ asset('css/app.css') }}?v=9"></head>
<body><main>
<div class="print report">
    <div class="head">
        <div><img src="{{ asset('img/hv-logo.jpg') }}" alt="HV Airconditioning"></div>
        <div class="r"><strong>Monthly sales report</strong><br>{{ $from->format('F Y') }}<br><span class="small muted">Made {{ now()->format('d M Y, g:i a') }} for {{ auth()->user()->name }}</span></div>
    </div>
    <p class="noprint"><a class="btn sm" href="{{ route('reports.monthly', ['month' => $from->copy()->subMonth()->format('Y-m')]) }}">‹ {{ $from->copy()->subMonth()->format('M Y') }}</a>
        <a class="btn sm" href="{{ route('reports.monthly', ['month' => $from->copy()->addMonth()->format('Y-m')]) }}">{{ $from->copy()->addMonth()->format('M Y') }} ›</a>
        <button class="btn sm primary" type="button" data-print>Print or save as PDF</button> <a class="btn sm" href="{{ route('reports.index') }}">Back</a></p>

    <h2>Headlines</h2>
    <table class="t kvt"><tbody>
        <tr><th>New projects</th><td class="num">{{ $summary['new'] }} (@moneyShort($summary['new_value']))</td><th>Won</th><td class="num">{{ $summary['won'] }} (@moneyShort($summary['won_value']))</td></tr>
        <tr><th>Lost</th><td class="num">{{ $summary['lost'] }} (@moneyShort($summary['lost_value']))</td><th>Win rate</th><td class="num">{{ $summary['win_rate'] !== null ? $summary['win_rate'].'%' : '—' }}</td></tr>
        <tr><th>Open pipeline now</th><td class="num" colspan="3">@moneyShort($summary['open_value'])</td></tr>
    </tbody></table>

    <h2>Targets vs achieved</h2>
    <table class="t"><thead><tr><th>Person</th><th>Branch</th><th class="r">Target</th><th class="r">Achieved</th><th class="r">%</th><th class="r">Orders</th></tr></thead><tbody>
        @forelse ($targets as $r)<tr><td>{{ $r->user->name }}</td><td>{{ $r->user->branch?->name }}</td><td class="r num">@moneyShort($r->target)</td><td class="r num">@moneyShort($r->achieved)</td><td class="r num">{{ $r->pct !== null ? $r->pct.'%' : '—' }}</td><td class="r num">{{ $r->orders }}</td></tr>
        @empty<tr><td colspan="6" class="empty">No targets.</td></tr>@endforelse
    </tbody></table>

    <h2>Orders won</h2>
    <table class="t"><thead><tr><th>Project</th><th>Client</th><th>Owner</th><th class="r">Value</th></tr></thead><tbody>
        @forelse ($won as $p)<tr><td>{{ $p->name }}</td><td>{{ $p->client?->name }}</td><td>{{ $p->owner?->name }}</td><td class="r num">@moneyShort($p->final_value ?? $p->value)</td></tr>
        @empty<tr><td colspan="4" class="empty">None this month.</td></tr>@endforelse
    </tbody></table>

    <h2>Lost, and why</h2>
    <table class="t"><thead><tr><th>Project</th><th>Client</th><th>Reason</th><th>Lost to</th><th class="r">Value</th></tr></thead><tbody>
        @forelse ($lost as $p)<tr><td>{{ $p->name }}</td><td>{{ $p->client?->name }}</td><td>{{ $p->lost_reason }}</td><td>{{ $p->winningCompetitor?->name }}</td><td class="r num">@moneyShort($p->value)</td></tr>
        @empty<tr><td colspan="5" class="empty">None this month.</td></tr>@endforelse
    </tbody></table>

    <h2>EMD and PBG due next month</h2>
    <table class="t"><thead><tr><th>Project</th><th>Type</th><th class="r">Amount</th><th>Due</th></tr></thead><tbody>
        @forelse ($guarantees as $g)<tr><td>{{ $g->project?->name }}</td><td>{{ $g->kind }}</td><td class="r num">@moneyShort($g->amount)</td><td>@date($g->due_on)</td></tr>
        @empty<tr><td colspan="4" class="empty">Nothing due.</td></tr>@endforelse
    </tbody></table>
    <p class="small muted">Confidential. Only projects visible to {{ auth()->user()->name }} are included.</p>
</div>
</main><script src="{{ asset('js/app.js') }}?v=9" defer></script></body></html>
