@extends('layouts.app')
@section('title', 'Tasks')
@section('content')
<div class="page-head"><h1>Tasks</h1></div>
<nav class="chips">@foreach (['mine' => 'My open', 'team' => 'Everyone I can see', 'done' => 'Done'] as $k => $l)<a class="chip" aria-current="{{ $show === $k ? 'true' : 'false' }}" href="{{ route('tasks.index', ['show' => $k]) }}">{{ $l }}</a>@endforeach</nav>
<div class="card mt"><ul class="list">
    @forelse ($tasks as $t)
        <li>
            @can('update', $t)<form method="post" action="{{ route('tasks.toggle', $t) }}">@csrf<button class="tick {{ $t->done_at ? '' : 'miss' }}" type="submit" aria-label="{{ $t->done_at ? 'Reopen' : 'Complete' }} “{{ $t->title }}”">{{ $t->done_at ? '✓' : '' }}</button></form>@endcan
            <div class="main"><span class="t">{{ $t->title }}</span><span class="m">@if ($t->project)<a href="{{ route('projects.show', $t->project) }}">{{ $t->project->name }}</a> · @endif{{ $t->assignee?->name }}</span></div>
            <div class="r">@if ($t->done_at)<span class="badge ok">Done {{ $t->done_at->format('d M') }}</span>@else @include('partials.due', ['date' => $t->due_on, 'label' => 'Due']) @endif</div>
        </li>
    @empty<li class="empty">No tasks here.</li>@endforelse
</ul></div>
@include('partials.pagination', ['paginator' => $tasks])
<form method="post" action="{{ route('tasks.store') }}" class="card mt" id="new-task">@csrf
    <div class="card-h"><h2>New task</h2></div>
    <div class="fgrid three">
        <div class="field"><label for="t-title">What</label><input id="t-title" name="title" maxlength="200" required></div>
        <div class="field"><label for="t-due">Due</label><input id="t-due" type="date" name="due_on" value="{{ today()->addDay()->format('Y-m-d') }}"></div>
        <div class="field"><label for="t-who">For</label><select id="t-who" name="assignee_id">@foreach ($assignable as $a)<option value="{{ $a->id }}" @selected($a->id === auth()->id())>{{ $a->name }}</option>@endforeach</select></div>
    </div>
    <button class="btn primary" type="submit">Add task</button>
</form>
@endsection
