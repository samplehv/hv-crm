@if ($p->pipeline === 'tender')
<dl class="kv">
    <dt>Portal</dt><dd>{{ $p->tender_portal ?? '—' }}</dd>
    <dt>Tender ID</dt><dd>{{ $p->tender_ref ?? '—' }}</dd>
    <dt>Go / no-go</dt><dd>{{ $p->go_decision === null ? 'Not decided' : ($p->go_decision ? 'Go' : 'No-go') }}</dd>
    <dt>Pre-bid</dt><dd>@date($p->prebid_date)</dd>
    <dt>Bid due</dt><dd>@date($p->bid_due)</dd>
    <dt>Bid submitted</dt><dd>@date($p->bid_submitted_on)</dd>
    <dt>Technical result</dt><dd>{{ config('crm.technical_results')[$p->technical_result] ?? 'Not out yet' }}</dd>
    <dt>Clarifications</dt><dd class="body">{{ $p->clarifications ?? '—' }}</dd>
    <dt>L1 / L2</dt><dd>{{ $p->l1_position ?? '—' }}</dd>
</dl>
@endif
<div class="sect-label">EMD and PBG</div>
@if ($p->guarantees->isEmpty())<p class="empty">None recorded yet.</p>@else
<div class="table-wrap"><table class="t cards">
    <thead><tr><th>Type</th><th class="r">Amount</th><th>Mode</th><th>Bank / number</th><th>Due / expiry</th><th>Status</th></tr></thead>
    <tbody>
    @foreach ($p->guarantees as $g)
        <tr><td>{{ $g->kind }}</td><td class="r num" data-l="Amount">@money($g->amount)</td><td data-l="Mode">{{ $g->mode ?? '—' }}</td><td data-l="Bank">{{ $g->bank }} {{ $g->number }}</td>
            <td data-l="Due">@date($g->due_on)</td>
            <td>@if ($canEdit)<form method="post" action="{{ route('guarantees.update', $g) }}">@csrf @method('put')<select name="status" data-autosubmit aria-label="Status">@foreach (App\Models\Guarantee::STATUS as $k => $l)<option value="{{ $k }}" @selected($g->status === $k)>{{ $l }}</option>@endforeach</select><noscript><button class="btn sm">Save</button></noscript></form>@else{{ App\Models\Guarantee::STATUS[$g->status] }}@endif</td></tr>
    @endforeach
    </tbody></table></div>
@endif
@if ($canEdit)
<details class="mt"><summary class="btn sm">+ Record EMD or PBG</summary>
<form method="post" action="{{ route('guarantees.store', $p) }}" class="mt">@csrf
    <div class="fgrid three">
        <div class="field"><label for="g-kind">Type</label><select id="g-kind" name="kind"><option>EMD</option><option>PBG</option></select></div>
        <div class="field"><label for="g-amount">Amount (₹) <span class="req">*</span></label><input id="g-amount" name="amount" inputmode="numeric" data-money required></div>
        <div class="field"><label for="g-mode">Mode</label><select id="g-mode" name="mode"><option value="">Choose…</option>@foreach (config('crm.guarantee_modes') as $m)<option>{{ $m }}</option>@endforeach</select></div>
        <div class="field"><label for="g-bank">Bank</label><input id="g-bank" name="bank" maxlength="80"></div>
        <div class="field"><label for="g-number">DD / BG number</label><input id="g-number" name="number" maxlength="60"></div>
        <div class="field"><label for="g-issued">Issued on</label><input id="g-issued" type="date" name="issued_on"></div>
        <div class="field"><label for="g-due">Refund due / expiry</label><input id="g-due" type="date" name="due_on"></div>
    </div>
    <button class="btn primary" type="submit">Save</button>
</form></details>
@endif
