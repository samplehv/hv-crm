@extends('layouts.app')
@section('title', 'BOQ '.$q->label())
@section('content')
@php $fmtPct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
<div class="page-head">
    <div><div class="eyebrow"><a href="{{ route('projects.show', [$q->project, 'tab' => 'quotes']) }}">{{ $q->project->name }}</a></div>
        <h1>BOQ {{ $q->label() }}</h1>
        <span class="badge {{ match ($q->status) { 'approved', 'sent' => 'ok', 'pending' => 'warn', 'rejected' => 'bad', default => '' } }}">{{ App\Models\Quote::STATUS[$q->status] }}</span>
        @if ($q->decided_at)<span class="muted small">· {{ $q->decider?->name ?? 'Auto' }} {{ $q->decided_at->format('d M Y') }}@if ($q->decision_note) · “{{ $q->decision_note }}”@endif</span>@endif
    </div>
    <div class="actions">
        <a class="btn sm" href="{{ route('quotes.print', $q) }}" target="_blank">Print</a>
        <a class="btn sm" href="{{ route('quotes.pdf', $q) }}">Download PDF</a>
        @if ($canSend)<form method="post" action="{{ route('quotes.sent', $q) }}">@csrf<button class="btn sm" type="submit">Mark sent to client</button></form>@endif
    </div>
</div>

@if ($q->status === 'pending')
<div class="banner">Waiting for director approval since {{ $q->submitted_at?->format('d M, g:i a') }} · {{ implode('; ', $reasons) }}
    @if ($canApprove)
    <form method="post" action="{{ route('quotes.decide', $q) }}" class="btnrow push">@csrf
        <label class="sr-only" for="d-note">Note</label><input id="d-note" name="note" placeholder="Note (needed to reject)" maxlength="500" class="inl">
        <button class="btn sm danger" name="decision" value="reject" type="submit">Reject</button>
        <button class="btn sm primary" name="decision" value="approve" type="submit">Approve</button>
    </form>
    @endif
</div>
@elseif ($canEdit && $reasons)
<div class="banner info">This revision will need director approval: {{ implode('; ', $reasons) }}.</div>
@endif

<form method="post" action="{{ route('quotes.update', $q) }}" class="card mt">@csrf @method('put')
    <div class="table-wrap">
    <table class="t quote">
        <thead><tr><th>Section</th><th>Description</th><th>Make / model</th><th>HSN</th><th>Unit</th><th class="r">Qty</th><th class="r">Rate (₹)</th>@if ($canSeeMargin)<th class="r">Cost (₹)</th>@endif<th class="r">GST %</th><th class="r">Amount</th></tr></thead>
        <tbody id="quote-rows">
        @foreach ($q->items as $i => $it)
            @include('quotes.row', ['i' => $it->id, 'it' => $it])
        @endforeach
        @if ($canEdit && $q->items->isEmpty())
            @include('quotes.row', ['i' => 'new0', 'it' => null])
        @endif
        </tbody>
    </table>
    </div>
    @if ($canEdit)
    <template id="row-tpl">@include('quotes.row', ['i' => '__i__', 'it' => null])</template>
    <div class="btnrow mt">
        <button class="btn sm" type="button" data-add-row>+ Add line</button>
        @if ($products->isNotEmpty())
        <label class="sr-only" for="pick-product">Price list item</label>
        <select id="pick-product" class="inl" data-product-pick>
            <option value="">Add from price list…</option>
            @foreach ($products->groupBy('section') as $section => $list)
            <optgroup label="{{ $section }}">@foreach ($list as $p)
                <option value="{{ $p->id }}" data-description="{{ $p->name }}" data-make="{{ $p->make }}" data-unit="{{ $p->unit }}" data-hsn="{{ $p->hsn }}" data-rate="{{ $p->rate }}" data-gst="{{ (int) $p->gst_pct }}" data-section="{{ $p->section }}"@if ($canSeeMargin) data-cost="{{ $p->cost }}"@endif>{{ $p->name }}{{ $p->make ? ' · '.$p->make : '' }} · @money($p->rate)/{{ $p->unit }}</option>
            @endforeach</optgroup>
            @endforeach
        </select>
        <button class="btn sm" type="button" data-add-product>Add</button>
        @endif
    </div>
    @endif

    <div class="grid g2 mt">
        <div>
            <div class="fgrid">
                <div class="field"><label for="discount_pct">Discount %</label><input id="discount_pct" name="discount_pct" inputmode="decimal" value="{{ $fmtPct($q->discount_pct) }}" @disabled(! $canEdit)></div>
                <div class="field"><label for="valid_days">Valid for (days)</label><input id="valid_days" name="valid_days" inputmode="numeric" value="{{ $q->valid_days }}" @disabled(! $canEdit)></div>
                <div class="field"><label for="place_of_supply">Place of supply (GST)</label><select id="place_of_supply" name="place_of_supply" @disabled(! $canEdit)>@foreach (config('crm.states') as $st)<option @selected(($q->place_of_supply ?: config('crm.company.state')) === $st)>{{ $st }}</option>@endforeach</select>
                    <div class="help">{{ $q->isInterState() ? 'Other state: IGST' : 'Same state as HV: CGST + SGST' }}</div></div>
                <div class="field wide"><label for="notes">Notes and terms</label><textarea id="notes" name="notes" maxlength="2000" @disabled(! $canEdit)>{{ $q->notes }}</textarea></div>
            </div>
        </div>
        <div class="card soft">
            <dl class="kv">
                <dt>Subtotal</dt><dd class="r num">@money($t['gross'])</dd>
                <dt>Discount ({{ $fmtPct($q->discount_pct) }}%)</dt><dd class="r num">− @money($t['discount'])</dd>
                <dt>Taxable value</dt><dd class="r num">@money($t['taxable'])</dd>
                <dt>{{ $q->isInterState() ? 'IGST' : 'CGST + SGST' }}</dt><dd class="r num">@money($t['gst'])</dd>
                <dt><strong>Grand total</strong></dt><dd class="r num"><strong>@money($t['total'])</strong></dd>
                @if ($canSeeMargin)
                <dt>Margin</dt><dd class="r">{{ $t['margin_pct'] === null ? 'Add costs to see margin' : $t['margin_pct'].'%' }}
                    @if ($t['margin_pct'] !== null && $t['margin_pct'] < config('crm.approval.min_margin_pct'))<span class="badge bad">Below {{ config('crm.approval.min_margin_pct') }}%</span>@endif</dd>
                @endif
            </dl>
        </div>
    </div>

    @if ($canEdit)
    <div class="formbar">
        <button class="btn" type="submit">Save draft</button>
    </div>
    @endif
</form>
@if ($canEmail)
<form method="post" action="{{ route('quotes.email', $q) }}" class="card mt">@csrf
    <div class="card-h"><h2>Email this quote to the client</h2></div>
    @if ($q->emailed_at)<p class="muted small">Last emailed {{ $q->emailed_at->format('d M Y, g:i a') }}@if ($q->emailedContact) to {{ $q->emailedContact->name }}@endif.</p>@endif
    @if ($emailTo->isEmpty())
        <p class="muted">No contact of {{ $q->project->client?->name }} has an email address you can use. Add one on the contact first.</p>
    @else
    <div class="fgrid">
        <div class="field"><label for="contact_id">To</label><select id="contact_id" name="contact_id" required>@foreach ($emailTo as $c)<option value="{{ $c->id }}" @selected($q->project->contact_id === $c->id)>{{ $c->name }}{{ $c->designation ? ', '.$c->designation : '' }} · {{ $c->email }}</option>@endforeach</select></div>
        <div class="field"><label class="check"><input type="checkbox" name="cc_me" value="1" checked> Send me a copy</label></div>
        <div class="field wide"><label for="mail-note">Message (optional)</label><textarea id="mail-note" name="note" maxlength="1000" placeholder="Anything to add above the standard covering note"></textarea></div>
    </div>
    <div class="formbar"><button class="btn primary" type="submit">Email PDF</button></div>
    @endif
</form>
@endif
@if ($canEdit)
<form method="post" action="{{ route('quotes.submit', $q) }}" class="mt btnrow">@csrf
    <button class="btn primary" type="submit">{{ $reasons ? 'Send for approval' : ($canSeeMargin ? 'Finalise (within limits)' : 'Submit') }}</button>
    <span class="small muted">Save your changes first. Approved revisions are locked; make a new revision to change them.</span>
</form>
@endif
@endsection
