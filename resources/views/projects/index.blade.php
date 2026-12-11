@extends('layouts.app')
@section('title', 'Projects')
@section('content')
@php
    $views = ['mine' => 'My open', 'open' => 'All open', 'week' => 'Bids due this week', 'stale' => 'No activity 14 d', 'won' => 'Won', 'lost' => 'Lost', 'all' => 'Everything'];
    $base = array_filter(['pipeline' => $filters['pipeline'] ?? null, 'owner' => $filters['owner'] ?? null, 'q' => $filters['q'] ?? null, 'layout' => $layout === 'board' ? 'board' : null]);
@endphp
<div class="page-head">
    <div><h1>Projects</h1><div class="muted">@moneyShort($sum) · {{ $count }} {{ Str::plural('project', $count) }}</div></div>
    <div class="actions">
        <a class="btn sm {{ $layout === 'list' ? 'primary' : '' }} hide-sm" href="{{ route('projects.index', array_merge(request()->except('layout', 'page'), ['layout' => 'list'])) }}">Cards</a>
        <a class="btn sm {{ $layout === 'board' ? 'primary' : '' }} hide-sm" href="{{ route('projects.index', array_merge(request()->except('layout', 'page'), ['layout' => 'board'])) }}">Board</a>
        @can('create', App\Models\Project::class)<a class="btn primary sm" href="{{ route('projects.create') }}">+ New project</a>@endcan
    </div>
</div>

<nav class="chips" aria-label="Views">
    @foreach ($views as $k => $label)
        <a class="chip" aria-current="{{ $view === $k ? 'true' : 'false' }}" href="{{ route('projects.index', $base + ['view' => $k]) }}">{{ $label }}</a>
    @endforeach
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
    <p class="muted small">Showing the {{ strtolower(config("crm.pipelines.$pipe.label")) }} pipeline. Open a project to move its stage; the checklist shows what each stage needs.</p>
    <div class="board">
        @foreach ($stages as $key => $st)
            @php $col = $projects->where('pipeline', $pipe)->where('stage', $key); @endphp
            <section class="col" aria-label="{{ $st['label'] }}">
                <h3>{{ $st['label'] }} <span class="muted">{{ $col->count() }} · @moneyShort($col->sum(fn ($p) => $p->displayValue()))</span></h3>
                @foreach ($col as $p) @include('partials.pcard', ['p' => $p]) @endforeach
            </section>
        @endforeach
    </div>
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
