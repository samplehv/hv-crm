<!DOCTYPE html>
<html lang="en-IN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Quotation {{ $q->label() }} · HV CRM</title><link rel="stylesheet" href="{{ asset('css/app.css') }}?v=9"></head>
<body><main>
@php($co = config('crm.company'))
<div class="print">
    <div class="head">
        <div><img src="{{ asset('img/hv-logo.jpg') }}" alt="{{ $co['legal_name'] }}"><div class="small muted">GSTIN: {{ $co['gstin'] }} · {{ $co['address'] }}</div></div>
        <div class="r"><strong>Quotation</strong><br>Ref: HV/{{ $q->project_id }}/{{ $q->label() }}<br>Date: {{ ($q->decided_at ?? $q->updated_at)->format('d M Y') }}<br>Valid for {{ $q->valid_days }} days</div>
    </div>
    @if (! in_array($q->status, ['approved', 'sent'], true))<div class="banner">Draft · not approved yet. Do not send.</div>@endif
    <p><strong>To:</strong> {{ $q->project->client?->name }}@if ($q->project->contact && ! $q->project->contact->erased_at)<br>Kind attn: {{ $q->project->contact->name }}{{ $q->project->contact->designation ? ', '.$q->project->contact->designation : '' }}@endif</p>
    <p><strong>Subject:</strong> {{ $q->project->name }}@if ($q->project->tender_ref) · Tender {{ $q->project->tender_ref }}@endif</p>
    <table class="t">
        <thead><tr><th>#</th><th>Description</th><th>Make</th><th>Unit</th><th class="r">Qty</th><th class="r">Rate (₹)</th><th class="r">Amount (₹)</th></tr></thead>
        <tbody>
        @foreach ($q->items->groupBy('section') as $section => $items)
            <tr><td colspan="7"><strong>{{ $section }}</strong></td></tr>
            @foreach ($items as $it)
            <tr><td>{{ $loop->parent->index + 1 }}.{{ $loop->iteration }}</td><td>{{ $it->description }}</td><td>{{ $it->make }}</td><td>{{ $it->unit }}</td>
                <td class="r num">{{ rtrim(rtrim(number_format($it->qty, 2), '0'), '.') }}</td><td class="r num">{{ \App\Support\Money::group($it->rate) }}</td><td class="r num">{{ \App\Support\Money::group((int) round($it->qty * $it->rate)) }}</td></tr>
            @endforeach
        @endforeach
        </tbody>
        <tfoot>
            <tr><td colspan="6" class="r">Subtotal</td><td class="r num">@money($t['gross'])</td></tr>
            @if ($t['discount'])<tr><td colspan="6" class="r">Discount</td><td class="r num">− @money($t['discount'])</td></tr>@endif
            <tr><td colspan="6" class="r">GST</td><td class="r num">@money($t['gst'])</td></tr>
            <tr><td colspan="6" class="r">Grand total</td><td class="r num">@money($t['total'])</td></tr>
        </tfoot>
    </table>
    @if ($q->notes)<div class="sect-label">Terms and notes</div><p class="body">{{ $q->notes }}</p>@endif
    <p class="mt">For {{ $co['legal_name'] }}<br><br><br>[Authorised signatory]</p>
    <p class="noprint mt"><a class="btn" href="{{ route('quotes.show', $q) }}">Back</a> <span class="muted small">Use your browser's Print → Save as PDF.</span></p>
</div>
</main></body></html>
