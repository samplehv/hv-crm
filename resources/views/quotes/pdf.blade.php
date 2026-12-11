{{-- Rendered only by dompdf (App\Support\QuotePdf), never served as a web page. --}}
@php
    $co = config('crm.company');
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $g = fn ($n) => \App\Support\Money::group((int) $n);
    $draft = ! in_array($q->status, ['approved', 'sent'], true);
@endphp
<!DOCTYPE html>
<html lang="en-IN"><head><meta charset="utf-8"><title>Quotation {{ $q->reference() }}</title>
<style>
    @page { margin: 28px 32px 40px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #1d2433; }
    .head { width: 100%; border-bottom: 2px solid #c8102e; padding-bottom: 8px; margin-bottom: 10px; }
    .head td { vertical-align: top; }
    .logo { height: 46px; }
    .co { font-size: 8.5px; color: #555; line-height: 1.45; }
    .title { font-size: 15px; font-weight: bold; letter-spacing: 1px; }
    .meta td { padding: 1px 0 1px 8px; }
    .draft { border: 1px solid #c8102e; color: #c8102e; padding: 5px; text-align: center; font-weight: bold; margin-bottom: 8px; }
    .to { margin: 6px 0 10px; line-height: 1.5; }
    table.t { width: 100%; border-collapse: collapse; }
    table.t th { background: #f2f3f5; border: 1px solid #c9ccd3; padding: 4px; text-align: left; font-size: 8.5px; }
    table.t td { border: 1px solid #dfe1e6; padding: 3px 4px; }
    .r { text-align: right; }
    .sec td { background: #fafafa; font-weight: bold; }
    .tot td { border: none; padding: 2px 4px; }
    .tot .big td { font-weight: bold; font-size: 11px; border-top: 1px solid #1d2433; }
    .words { margin: 6px 0; font-style: italic; }
    .h { font-weight: bold; margin: 12px 0 4px; }
    .terms { white-space: pre-line; line-height: 1.5; }
    .sign { margin-top: 26px; }
    .foot { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 7.5px; color: #888; text-align: center; }
</style></head>
<body>
<div class="foot">{{ $co['legal_name'] }} · GSTIN {{ $co['gstin'] }} · {{ $q->reference() }}</div>
<table class="head"><tr>
    <td>@if ($logo)<img class="logo" src="{{ $logo }}" alt="HV">@endif
        <div class="co">{{ $co['legal_name'] }}<br>{{ $co['address'] }}<br>GSTIN: {{ $co['gstin'] }} · {{ $co['phone'] }} · {{ $co['email'] }}</div></td>
    <td class="r"><div class="title">QUOTATION</div>
        <table class="meta" align="right">
            <tr><td>Ref</td><td>{{ $q->reference() }}</td></tr>
            <tr><td>Date</td><td>{{ ($q->decided_at ?? $q->updated_at)->format('d M Y') }}</td></tr>
            <tr><td>Valid for</td><td>{{ $q->valid_days }} days</td></tr>
            <tr><td>Place of supply</td><td>{{ $q->place_of_supply ?: $co['state'] }}</td></tr>
        </table></td>
</tr></table>

@if ($draft)<div class="draft">DRAFT · NOT APPROVED · DO NOT SEND</div>@endif

<div class="to"><strong>To:</strong> {{ $q->project->client?->name }}@if ($q->project->client?->address)<br>{{ $q->project->client->address }}@endif
    @if ($q->project->client?->gstin)<br>GSTIN: {{ $q->project->client->gstin }}@endif
    @if ($q->project->contact && ! $q->project->contact->erased_at)<br>Kind attn: {{ $q->project->contact->name }}{{ $q->project->contact->designation ? ', '.$q->project->contact->designation : '' }}@endif
    <br><strong>Subject:</strong> {{ $q->project->name }}@if ($q->project->tender_ref) · Tender {{ $q->project->tender_ref }}@endif</div>

<table class="t">
    <thead><tr><th>#</th><th>Description</th><th>Make</th><th>HSN/SAC</th><th>Unit</th><th class="r">Qty</th><th class="r">Rate (Rs.)</th><th class="r">GST %</th><th class="r">Amount (Rs.)</th></tr></thead>
    <tbody>
    @foreach ($q->items->groupBy('section') as $section => $items)
        <tr class="sec"><td colspan="9">{{ $section }}</td></tr>
        @foreach ($items as $it)
        <tr><td>{{ $loop->parent->index + 1 }}.{{ $loop->iteration }}</td><td>{{ $it->description }}</td><td>{{ $it->make }}</td><td>{{ $it->hsn }}</td><td>{{ $it->unit }}</td>
            <td class="r">{{ $qty($it->qty) }}</td><td class="r">{{ $g($it->rate) }}</td><td class="r">{{ $qty($it->gst_pct) }}</td><td class="r">{{ $g(round($it->qty * $it->rate)) }}</td></tr>
        @endforeach
    @endforeach
    </tbody>
</table>

<table class="tot" width="100%"><tr><td width="55%" valign="top">
    <div class="h">GST summary</div>
    <table class="t">
        <thead><tr><th class="r">GST rate</th><th class="r">Taxable (Rs.)</th>@if ($inter)<th class="r">IGST (Rs.)</th>@else<th class="r">CGST (Rs.)</th><th class="r">SGST (Rs.)</th>@endif</tr></thead>
        <tbody>@foreach ($gst as $row)
            <tr><td class="r">{{ $qty($row['rate']) }}%</td><td class="r">{{ $g($row['taxable']) }}</td>
                @if ($inter)<td class="r">{{ $g($row['tax']) }}</td>@else<td class="r">{{ $g(intdiv($row['tax'], 2)) }}</td><td class="r">{{ $g($row['tax'] - intdiv($row['tax'], 2)) }}</td>@endif</tr>
        @endforeach</tbody>
    </table>
</td><td valign="top">
    <table width="100%">
        <tr><td class="r">Subtotal</td><td class="r">{{ $g($t['gross']) }}</td></tr>
        @if ($t['discount'])<tr><td class="r">Discount</td><td class="r">- {{ $g($t['discount']) }}</td></tr>@endif
        <tr><td class="r">Taxable value</td><td class="r">{{ $g($t['taxable']) }}</td></tr>
        <tr><td class="r">{{ $inter ? 'IGST' : 'CGST + SGST' }}</td><td class="r">{{ $g($t['gst']) }}</td></tr>
        <tr class="big"><td class="r">Grand total (Rs.)</td><td class="r">{{ $g($t['total']) }}</td></tr>
    </table>
</td></tr></table>
<div class="words">{{ \App\Support\Money::words($t['total']) }}</div>

<div class="h">Terms and notes</div>
<div class="terms">{{ $q->notes ?: $co['quote_terms'] }}</div>

<div class="sign">For {{ $co['legal_name'] }}<br><br><br>Authorised signatory @if ($q->project->owner)<br><span class="co">Prepared by {{ $q->project->owner->name }}</span>@endif</div>
</body></html>
