@php $ns = $p->nextStep(); @endphp
<div class="peek-head">
    <div class="muted small">Project · {{ config("crm.pipelines.{$p->pipeline}.label") }}</div>
    <h2 id="peek-h">{{ $p->name }}</h2>
    <div class="muted">{{ $p->client?->name ?? 'No client' }}</div>
</div>
<div class="peek-facts">
    <div><span class="k">Value</span><span class="v">@moneyShort($p->displayValue())</span></div>
    <div><span class="k">Stage</span><span class="v">{{ $p->stageLabel() }}</span></div>
    <div><span class="k">Forecast</span><span class="v">{{ $p->forecast() }}</span></div>
    <div><span class="k">Owner</span><span class="v">{{ $p->owner?->name ?? '—' }}</span></div>
    @if ($p->bid_due)<div><span class="k">Bid due</span><span class="v">@date($p->bid_due)</span></div>@endif
    @if ($p->expected_close)<div><span class="k">Expected close</span><span class="v">@date($p->expected_close)</span></div>@endif
</div>
@if ($ns)<p class="peek-next"><span class="dot {{ $ns['state'] }}"></span>{{ $ns['label'] }}</p>@endif
<h3 class="peek-sub">Open tasks</h3>
<ul class="peek-list">
    @forelse ($tasks as $t)<li><span>{{ $t->title }}</span><span class="muted small">{{ $t->assignee?->name }}{{ $t->due_on ? ' · ' : '' }}@if ($t->due_on)@date($t->due_on)@endif</span></li>
    @empty<li class="muted">Nothing planned.</li>@endforelse
</ul>
<h3 class="peek-sub">Latest activity</h3>
<ul class="peek-list">
    @forelse ($activities as $a)<li><span>{{ Str::limit($a->body ?: config("crm.activity_types.{$a->type}", ucfirst($a->type)), 120) }}</span><span class="muted small">{{ $a->user?->name }} · {{ $a->created_at->diffForHumans() }}</span></li>
    @empty<li class="muted">No activity yet.</li>@endforelse
</ul>
@if ($p->contact && ! $p->contact->erased_at)<p class="small"><span class="muted">Main contact:</span> {{ $p->contact->name }}{{ $p->contact->designation ? ', '.$p->contact->designation : '' }}</p>@endif
<div class="btnrow"><button class="btn" type="button" data-close>Close</button><a class="btn primary" href="{{ route('projects.show', $p) }}">Open project</a></div>
