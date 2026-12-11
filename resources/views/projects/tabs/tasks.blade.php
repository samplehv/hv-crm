<ul class="list">
    @forelse ($tasks as $t)
        <li>
            @can('update', $t)
            <form method="post" action="{{ route('tasks.toggle', $t) }}">@csrf<button class="tick {{ $t->done_at ? '' : 'miss' }}" type="submit" aria-label="{{ $t->done_at ? 'Reopen' : 'Complete' }} “{{ $t->title }}”">{{ $t->done_at ? '✓' : '' }}</button></form>
            @endcan
            <div class="main"><span class="t">{{ $t->title }}</span><span class="m">{{ $t->assignee?->name }} · @date($t->due_on)</span></div>
            @if ($t->isOverdue())<span class="badge bad">Overdue</span>@endif
        </li>
    @empty<li class="empty">No tasks for this project.</li>@endforelse
</ul>
@if ($canEdit)
<form method="post" action="{{ route('tasks.store') }}" class="mt">@csrf
    <input type="hidden" name="project_id" value="{{ $p->id }}">
    <div class="fgrid three">
        <div class="field"><label for="t-title">New task</label><input id="t-title" name="title" maxlength="200" required placeholder="e.g. Call consultant about pre-bid"></div>
        <div class="field"><label for="t-due">Due</label><input id="t-due" type="date" name="due_on" value="{{ today()->addDay()->format('Y-m-d') }}"></div>
        <div class="field"><label for="t-who">For</label><select id="t-who" name="assignee_id">@foreach ($assignable as $a)<option value="{{ $a->id }}" @selected($a->id === auth()->id())>{{ $a->name }}</option>@endforeach</select></div>
    </div>
    <button class="btn" type="submit">Add task</button>
</form>
@endif
