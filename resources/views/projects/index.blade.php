@extends('layouts.app')
@section('title', 'Projects')
@section('content')
@php
    $views = ['mine' => 'My open', 'open' => 'All open', 'week' => 'Bids due this week', 'stale' => 'No activity 14 d', 'nostep' => 'No next step', 'won' => 'Won', 'lost' => 'Lost', 'all' => 'Everything'];
    $base = array_filter(['pipeline' => $filters['pipeline'] ?? null, 'owner' => $filters['owner'] ?? null, 'q' => $filters['q'] ?? null, 'layout' => $layout === 'board' ? 'board' : null]);
@endphp
<div class="page-head">
    <div><h1>Projects</h1><div class="muted">@moneyShort($sum) · {{ $count }} {{ Str::plural('project', $count) }}</div></div>
    <div class="actions">
        <a class="btn sm {{ $layout === 'list' ? 'primary' : '' }} hide-sm" href="{{ route('projects.index', array_merge(request()->except('layout', 'page'), ['layout' => 'list'])) }}">Cards</a>
        <a class="btn sm {{ $layout === 'board' ? 'primary' : '' }} hide-sm" href="{{ route('projects.index', array_merge(request()->except('layout', 'page', 'select'), ['layout' => 'board'])) }}">Board</a>
        @if (auth()->user()->hasPerm('projects.reassign'))<a class="btn sm {{ $select ? 'primary' : '' }} hide-sm" href="{{ route('projects.index', $select ? request()->except('select', 'page') : array_merge(request()->except('layout', 'page'), ['layout' => 'list', 'select' => 1])) }}">{{ $select ? 'Done selecting' : 'Select' }}</a>@endif
        @can('create', App\Models\Project::class)<a class="btn primary sm" href="{{ route('projects.create') }}">+ New project</a>@endcan
    </div>
</div>

<nav class="chips" aria-label="Views">
    @foreach ($views as $k => $label)
        <a class="chip" aria-current="{{ $view === $k ? 'true' : 'false' }}" href="{{ route('projects.index', $base + ['view' => $k]) }}">{{ $label }}</a>
    @endforeach
    @foreach ($savedViews as $sv)
        <span class="chip saved" aria-current="{{ collect($sv->params)->sortKeys()->all() == collect(array_filter(['view' => $view] + request()->only(App\Models\SavedView::KEYS)))->sortKeys()->all() ? 'true' : 'false' }}">
            <a href="{{ route('projects.index', $sv->params) }}">{{ $sv->name }}</a>
            <form method="post" action="{{ route('views.destroy', $sv) }}">@csrf @method('DELETE')<button type="submit" aria-label="Remove saved view {{ $sv->name }}">×</button></form>
        </span>
    @endforeach
    <details class="menu saveview">
        <summary class="chip">+ Save view</summary>
        <form class="menu-pop" method="post" action="{{ route('views.store') }}">@csrf
            @foreach (array_filter(['view' => $view] + request()->only(App\Models\SavedView::KEYS)) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <label for="sv-name">Name this view</label>
            <input id="sv-name" name="name" maxlength="40" required placeholder="e.g. My Noida hospitals">
            <button class="btn primary sm" type="submit">Save</button>
        </form>
    </details>
</nav>

<form class="card mt" method="get" action="{{ route('projects.index') }}">
    <input type="hidden" name="view" value="{{ $view }}">
    <input type="hidden" name="layout" value="{{ $layout }}">
    <div class="fgrid three">
        <div class="field"><label for="f-q">Search</label><input id="f-q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, tender ID or client"></div>
        <div class="field"><label for="f-p">Pipeline</label>
            <select id="f-p" name="pipeline" data-autosubmit><option value="">Both</option>
                @foreach (config('crm.pipelines') as $k => $pl)<option value="{{ $k }}" @selected(($filters['pipeline'] ?? '') === $k)>{{ $pl['label'] }}</option>@endforeach
            </select></div>
        @if (auth()->user()->scope() !== 'own')
        <div class="field"><label for="f-o">Owner</label>
            <select id="f-o" name="owner" data-autosubmit><option value="">Anyone</option>
                @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((int) ($filters['owner'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach
            </select></div>
        @endif
    </div>
    <noscript><button class="btn sm" type="submit">Apply</button></noscript>
</form>

<div class="mt">
@if ($layout === 'board')
    @php $pipe = $filters['pipeline'] ?? 'tender'; $stages = config("crm.pipelines.$pipe.stages"); @endphp
    <p class="muted small">Showing the {{ strtolower(config("crm.pipelines.$pipe.label")) }} pipeline. Drag a card to another stage; if that stage needs details, the project's checklist opens. The dot shows the next step: <span class="dot today"></span> today, <span class="dot overdue"></span> overdue, <span class="dot planned"></span> planned, <span class="dot none"></span> nothing planned.</p>
    <div class="board">
        @foreach ($stages as $key => $st)
            @php $col = $projects->where('pipeline', $pipe)->where('stage', $key); @endphp
            <section class="col" aria-label="{{ $st['label'] }}" data-stage="{{ $key }}">
                <h3>{{ $st['label'] }} <span class="muted">{{ $col->count() }} · @moneyShort($col->sum(fn ($p) => $p->displayValue()))</span></h3>
                @foreach ($col as $p) @include('partials.pcard', ['p' => $p, 'board' => true]) @endforeach
            </section>
        @endforeach
    </div>
@elseif ($select)
    <form method="post" action="{{ route('projects.bulk') }}" class="card">@csrf
        <div class="table-wrap"><table class="t">
            <thead><tr><th><span class="sr-only">Select</span></th><th>Project</th><th>Client</th><th>Stage</th><th>Owner</th><th class="r">Value</th><th>Next step</th></tr></thead>
            <tbody>
            @forelse ($projects as $p)
                @php $ns = $p->nextStep(); @endphp
                <tr><td><input type="checkbox" name="ids[]" value="{{ $p->id }}" id="sel-{{ $p->id }}" aria-label="Select {{ $p->name }}"></td>
                    <td><label for="sel-{{ $p->id }}">{{ $p->name }}</label></td><td>{{ $p->client?->name }}</td><td>{{ $p->stageLabel() }}</td>
                    <td>{{ $p->owner?->name }}</td><td class="r num">@moneyShort($p->displayValue())</td>
                    <td>@if ($ns)<span class="dot {{ $ns['state'] }}"></span> {{ $ns['label'] }}@endif</td></tr>
            @empty<tr><td colspan="7" class="muted">No projects in this view.</td></tr>@endforelse
            </tbody>
        </table></div>
        <div class="bulkbar">
            <div class="field"><label for="b-act">With the selected</label>
                <select id="b-act" name="action"><option value="reassign">Reassign to</option><option value="task">Add a follow-up task</option></select></div>
            <div class="field"><label for="b-owner">New owner</label>
                <select id="b-owner" name="owner_id"><option value="">Choose…</option>@foreach ($owners as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select></div>
            <div class="field"><label for="b-title">Task</label><input id="b-title" name="title" maxlength="200" placeholder="e.g. Call about revised BOQ"></div>
            <div class="field"><label for="b-due">Due</label><input id="b-due" type="date" name="due_on" value="{{ today()->addDays(2)->format('Y-m-d') }}"></div>
            <button class="btn primary" type="submit">Apply</button>
        </div>
        <p class="small muted">Tasks go to each project's owner. Projects you can't change are skipped.</p>
    </form>
    @include('partials.pagination', ['paginator' => $projects])
@else
    <div class="pcards">
        @forelse ($projects as $p)
            @include('partials.pcard', ['p' => $p])
        @empty
            <div class="card empty">No projects in this view. @can('create', App\Models\Project::class)<a href="{{ route('projects.create') }}">New project</a>@endcan</div>
        @endforelse
    </div>
    @include('partials.pagination', ['paginator' => $projects])
@endif
</div>
@endsection
