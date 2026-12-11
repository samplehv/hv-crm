@extends('layouts.app')
@section('title', 'Project')
@section('bodyclass', 'has-actionbar')
@section('content')
@php
    $u = auth()->user();
    $stages = $p->stages(); $keys = array_keys($stages);
    $curIdx = array_search($p->stage, $keys, true); $lost = $p->stage === 'lost';
    $labels = config('crm.field_labels');
    $contact = $p->contact; $canCall = $contact && $contact->canBeContacted();
    $tabs = ['activity' => 'Activity', 'details' => 'Details', 'tender' => $p->pipeline === 'tender' ? 'Tender & EMD' : 'Guarantees', 'quotes' => 'Quotes ('.$quotes->count().')', 'tasks' => 'Tasks ('.$tasks->whereNull('done_at')->count().')', 'documents' => 'Documents ('.$documents->count().')', 'access' => 'Access'];
@endphp

<div class="card">
    <div class="btnrow">
        <span class="muted small">Project · {{ config("crm.pipelines.{$p->pipeline}.label") }}</span>
        <span class="btnrow push">
            @if ($canEdit)<a class="btn sm" href="{{ route('projects.edit', $p) }}">Edit</a>@endif
            @if ($canEdit && $p->isOpen())<button class="btn sm" type="button" data-open="dlg-lost">Mark lost</button>@endif
            @if ($canEdit && $lost)<form method="post" action="{{ route('projects.reopen', $p) }}">@csrf<button class="btn sm" type="submit">Reopen</button></form>@endif
            @can('delete', $p)<form method="post" action="{{ route('projects.destroy', $p) }}" data-confirm="Delete “{{ $p->name }}”? This cannot be undone.">@csrf @method('delete')<button class="btn sm danger" type="submit">Delete</button></form>@endcan
        </span>
    </div>
    <h1 class="ptitle">{{ $p->name }}</h1>
    <div class="muted">@if ($p->client)<a href="{{ route('clients.show', $p->client) }}">{{ $p->client->name }}</a>@endif @if ($p->consultant) · Consultant: <a href="{{ route('clients.show', $p->consultant) }}">{{ $p->consultant->name }}</a>@endif</div>

    <div class="highlights">
        <div class="fact"><div class="k">Value</div><div class="v num">@moneyShort($p->displayValue())</div><div class="s">{{ $p->probability() }}% · @include('partials.stage-badge', ['p' => $p])</div></div>
        <div class="fact"><div class="k">Stage</div><div class="v">{{ $p->stageLabel() }}</div><div class="s">@if ($lost){{ $p->lost_reason }}@else Stage {{ $p->stageNumber() }} of {{ count($stages) }}@endif</div></div>
        @if ($p->pipeline === 'tender')
            @php $bd = $p->bid_due ? (int) today()->diffInDays($p->bid_due, false) : null; @endphp
            <div class="fact"><div class="k">Bid due</div><div class="v">@date($p->bid_due)</div>
                @if ($bd !== null && $p->isOpen())<div class="s {{ $bd < 0 ? 'bad' : ($bd <= 3 ? 'warn' : '') }}">{{ $bd < 0 ? 'Overdue '.abs($bd).' days' : ($bd === 0 ? 'Today' : 'in '.$bd.' days') }}</div>@endif</div>
            @php $emd = $p->guarantees->firstWhere('kind', 'EMD'); @endphp
            <div class="fact"><div class="k">EMD</div><div class="v">{{ $emd ? \App\Support\Money::short($emd->amount) : 'Not recorded' }}</div><div class="s">{{ $emd ? ($emd->mode ?? '').' · '.(App\Models\Guarantee::STATUS[$emd->status] ?? '') : '' }}</div></div>
        @else
            <div class="fact"><div class="k">Expected close</div><div class="v">@date($p->expected_close)</div></div>
            <div class="fact"><div class="k">Requirement</div><div class="v">{{ $p->requirement_type ?? '—' }}</div></div>
        @endif
        <div class="fact"><div class="k">Owner</div><div class="v">{{ $p->owner?->shortName() ?? '—' }}</div><div class="s">{{ $p->branch?->name }}</div></div>
        <div class="fact"><div class="k">Last activity</div><div class="v">{{ $p->last_activity_at?->diffForHumans() ?? 'Never' }}</div>@if ($p->isStale())<div class="s warn">Stale</div>@endif</div>
    </div>

    @foreach ($quotes->where('status', 'pending') as $q)
        <div class="banner mt"><span>Waiting for director approval since {{ $q->submitted_at?->format('d M') }} · {{ $q->label() }} · {{ implode('; ', $q->approvalReasons(auth()->user()->hasPerm('quotes.margin'))) }}</span><a class="btn sm push" href="{{ route('quotes.show', $q) }}">Open {{ $q->label() }}</a></div>
    @endforeach

    {{-- Stage bar (desktop) --}}
    <nav class="stagebar" aria-label="Stages">
        @foreach ($stages as $k => $st)
            @php $i = array_search($k, $keys, true); @endphp
            <a href="{{ route('projects.show', [$p, 'to' => $k]) }}" class="{{ $lost ? '' : ($k === $p->stage ? 'cur' : ($i < $curIdx ? 'done' : ($k === $target ? 'preview' : ''))) }}" aria-current="{{ $k === $p->stage ? 'step' : 'false' }}">@if (! $lost && $i < $curIdx)✓ @endif{{ $st['label'] }}</a>
        @endforeach
    </nav>
    {{-- Stage track (phone) --}}
    <div class="track-wrap">
        <div class="track {{ $lost ? 'lost' : '' }}" aria-hidden="true">
            @foreach ($keys as $i => $k)
                @if ($i > 0)<span class="line {{ ! $lost && $i <= $curIdx ? 'done' : '' }}"></span>@endif
                <span class="dot {{ ! $lost && $i < $curIdx ? 'done' : (! $lost && $i === $curIdx ? 'cur' : '') }}"></span>
            @endforeach
        </div>
        <div class="muted small">{{ $lost ? 'Lost · '.$p->lost_reason : 'Stage '.$p->stageNumber().' of '.count($stages).' · '.$p->stageLabel() }}</div>
    </div>
</div>

<div class="split mt">
    <div class="stack">
        @if ($target && ! $lost && $canEdit)
        <section class="card" aria-labelledby="gate-h">
            <div class="card-h"><h2 id="gate-h">To move to {{ $stages[$target]['label'] }}</h2>
                <form class="more" method="get"><label class="sr-only" for="to">Preview another stage</label>
                    <select id="to" name="to" data-autosubmit class="selsm">@foreach ($stages as $k => $st)@if ($k !== $p->stage)<option value="{{ $k }}" @selected($k === $target)>{{ $st['label'] }}</option>@endif @endforeach</select></form></div>
            @php $reqs = App\Support\StageGate::needed($p, $target); @endphp
            @if (array_search($target, $keys, true) > $curIdx)
            <ul class="checklist">
                @foreach ($reqs as $req)
                    @php $ok = ! in_array($req, $missing, true); @endphp
                    <li><span class="tick {{ $ok ? '' : 'miss' }}" aria-hidden="true">{{ $ok ? '✓' : '' }}</span>
                        <span class="grow">{{ $labels[$req] ?? $req }}<span class="sr-only">{{ $ok ? ' (done)' : ' (missing)' }}</span></span>
                        @if (! $ok)
                            @include('projects.partials.inline-field', ['req' => $req])
                        @endif
                    </li>
                @endforeach
            </ul>
            @if (! empty($stages[$p->stage]['tips']))<div class="sect-label">Tips for {{ $p->stageLabel() }}</div><ul class="tips">@foreach ($stages[$p->stage]['tips'] as $tip)<li>{{ $tip }}</li>@endforeach</ul>@endif
            <form method="post" action="{{ route('projects.stage', $p) }}" class="mt">@csrf
                <input type="hidden" name="stage" value="{{ $target }}">
                <button class="btn primary" type="submit" @disabled(count($missing) > 0)>Move to {{ $stages[$target]['label'] }}</button>
                @if (count($missing))<div class="help">Fill {{ count($missing) }} {{ Str::plural('item', count($missing)) }} to move on.</div>@endif
            </form>
            @else
            <form method="post" action="{{ route('projects.stage', $p) }}">@csrf
                <input type="hidden" name="stage" value="{{ $target }}">
                <div class="field"><label for="back-note">Why move back to {{ $stages[$target]['label'] }}? <span class="req">*</span></label><input id="back-note" name="note" maxlength="1000" required></div>
                <button class="btn" type="submit">Move back</button>
            </form>
            @endif
        </section>
        @endif

        <section class="card">
            <nav class="ptabs" aria-label="Project sections">
                @foreach ($tabs as $k => $label)<a href="{{ route('projects.show', [$p, 'tab' => $k]) }}" aria-current="{{ $tab === $k ? 'true' : 'false' }}">{{ $label }}</a>@endforeach
            </nav>
            @include('projects.tabs.'.$tab)
        </section>
    </div>

    <aside class="stack sticky">
        @if ($contact)
        <section class="card">
            <div class="card-h"><h2>Main contact</h2></div>
            <a href="{{ route('contacts.show', $contact) }}"><strong>{{ $contact->name }}</strong></a>
            <div class="muted">{{ $contact->designation }}</div>
            @if ($canCall)
            <div class="btnrow mt">
                @if ($contact->phone)<a class="btn sm" href="tel:{{ $contact->phone }}" data-log="call">@include('partials.icon', ['i' => 'phone']) Call</a>
                <a class="btn sm wa" href="https://wa.me/{{ $contact->whatsappNumber() }}" target="_blank" rel="noopener noreferrer" data-log="whatsapp">@include('partials.icon', ['i' => 'wa']) WhatsApp</a>@endif
                @if ($contact->email)<a class="btn sm" href="mailto:{{ $contact->email }}">@include('partials.icon', ['i' => 'mail']) Email</a>@endif
            </div>
            @if ($contact->phone)
                @php $wa = $contact->whatsappTemplates($u, $p); @endphp
                @if ($wa)
                <details class="menu mt"><summary class="btn sm wa">@include('partials.icon', ['i' => 'wa']) Send a template</summary>
                    <div class="menu-pop">@foreach ($wa as $t)<a href="{{ $t['url'] }}" target="_blank" rel="noopener noreferrer" data-log="whatsapp">{{ $t['label'] }}</a>@endforeach</div></details>
                @elseif ($u->can('update', $contact))
                <form method="post" action="{{ route('contacts.whatsapp', $contact) }}" class="mt" data-confirm="Confirm {{ $contact->name }} has agreed to receive WhatsApp messages from HV?">@csrf<input type="hidden" name="consent" value="1">
                    <button class="btn sm" type="submit">Record WhatsApp consent</button> <span class="small muted">needed for message templates</span></form>
                @endif
            @endif
            @else
            <p class="small muted">This person withdrew consent. Calls, WhatsApp and email are off.</p>
            @endif
        </section>
        @endif
        <section class="card">
            <div class="card-h"><h2>Upcoming tasks</h2><a class="more" href="{{ route('projects.show', [$p, 'tab' => 'tasks']) }}">All</a></div>
            <ul class="list">
                @forelse ($tasks->whereNull('done_at')->take(5) as $t)
                    <li><div class="main"><span class="t">{{ $t->title }}</span><span class="m">{{ $t->assignee?->name }} · @date($t->due_on)</span></div>
                        @if ($t->isOverdue())<span class="badge bad">Overdue</span>@endif</li>
                @empty<li class="empty">No open tasks.</li>@endforelse
            </ul>
        </section>
    </aside>
</div>

@if ($canEdit)
<div class="actionbar show-sm">
    @if ($canCall && $contact->phone)
        <a class="btn round" href="tel:{{ $contact->phone }}" data-log="call" aria-label="Call {{ $contact->name }}">@include('partials.icon', ['i' => 'phone'])</a>
        <a class="btn round wa" href="https://wa.me/{{ $contact->whatsappNumber() }}" target="_blank" rel="noopener noreferrer" data-log="whatsapp" aria-label="WhatsApp {{ $contact->name }}">@include('partials.icon', ['i' => 'wa'])</a>
    @endif
    <button class="btn primary" type="button" data-open="dlg-log">Log activity</button>
</div>

<dialog id="dlg-log" aria-labelledby="log-h">
    <h2 id="log-h">Log activity</h2>
    @include('projects.partials.log-form')
</dialog>

<dialog id="dlg-lost" aria-labelledby="lost-h">
    <h2 id="lost-h">Mark “{{ $p->name }}” as lost?</h2>
    <form method="post" action="{{ route('projects.lost', $p) }}">@csrf
        <div class="field"><label for="lost_reason">Reason <span class="req">*</span></label>
            <select id="lost_reason" name="lost_reason" required><option value="">Choose…</option>@foreach (config('crm.lost_reasons') as $r)<option>{{ $r }}</option>@endforeach</select></div>
        <div class="field"><label for="winning_competitor_id">Who won</label>
            <select id="winning_competitor_id" name="winning_competitor_id"><option value="">Not known</option>@foreach ($competitors as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div class="field"><label for="l1_rate">L1 rate (₹)</label><input id="l1_rate" name="l1_rate" inputmode="numeric"></div>
        <div class="field"><label for="lost-note">Note</label><input id="lost-note" name="note" maxlength="1000"></div>
        <div class="btnrow"><button class="btn" type="button" data-close>Cancel</button><button class="btn danger" type="submit">Mark lost</button></div>
    </form>
</dialog>
@endif
@endsection
