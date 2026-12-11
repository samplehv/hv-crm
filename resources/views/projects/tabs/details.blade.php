<div class="sect-label">Basic</div>
<dl class="kv">
    <dt>Client</dt><dd>{{ $p->client?->name ?? '—' }}</dd>
    <dt>Main contact</dt><dd>{{ $p->contact?->name ?? '—' }}</dd>
    <dt>Consultant</dt><dd>{{ $p->consultant?->name ?? '—' }}</dd>
    <dt>Source</dt><dd>{{ $p->source ?? '—' }}</dd>
    <dt>Requirement</dt><dd>{{ $p->requirement_type ?? '—' }}</dd>
    <dt>Owner</dt><dd>{{ $p->owner?->name ?? '—' }} @if ($p->branch)· {{ $p->branch->name }}@endif</dd>
</dl>
<div class="sect-label">Value and forecast</div>
<dl class="kv">
    <dt>Estimated value</dt><dd class="num">@money($p->value)</dd>
    <dt>Final value</dt><dd class="num">@money($p->final_value)</dd>
    <dt>Probability</dt><dd>{{ $p->probability() }}% · {{ $p->forecast() }}</dd>
    <dt>Expected close</dt><dd>@date($p->expected_close)</dd>
</dl>
<div class="sect-label">Survey and award</div>
<dl class="kv">
    <dt>Survey</dt><dd>@date($p->survey_date) @if ($p->surveyEngineer)· {{ $p->surveyEngineer->name }}@endif</dd>
    <dt>LOA</dt><dd>{{ $p->loa_number ?? '—' }} @if ($p->loa_date)· @date($p->loa_date)@endif</dd>
    <dt>Work order / PO</dt><dd>{{ $p->po_number ?? '—' }}</dd>
    <dt>Handed over</dt><dd>{{ $p->handover_done ? 'Yes' : 'No' }}</dd>
    @if ($p->stage === 'lost')
    <dt>Lost reason</dt><dd>{{ $p->lost_reason }}</dd>
    <dt>Who won</dt><dd>{{ $p->winningCompetitor?->name ?? 'Not known' }} @if ($p->l1_rate)· L1 @money($p->l1_rate)@endif</dd>
    @endif
</dl>
<p class="small muted mt">Created {{ $p->created_at->format('d M Y') }} · updated {{ $p->updated_at->diffForHumans() }}</p>
