<p class="muted">Who can see this project: admins and directors; {{ $p->branch ? 'sales managers of '.$p->branch->name : 'sales managers of its branch' }}; the owner ({{ $p->owner?->name ?? 'none' }}); and anyone it is shared with below.</p>
<ul class="list">
    @forelse ($p->shares as $s)
        <li><div class="main"><span class="t">{{ $s->user->name }}</span><span class="m">{{ $s->user->roleLabel() }} · {{ $s->can_edit ? 'Can edit' : 'View only' }}</span></div>
            @if ($canShare)<form method="post" action="{{ route('projects.unshare', [$p, $s]) }}">@csrf @method('delete')<button class="btn sm" type="submit">Remove</button></form>@endif</li>
    @empty<li class="empty">Not shared with anyone else.</li>@endforelse
</ul>
@if ($canShare && $shareable->count())
<form method="post" action="{{ route('projects.share', $p) }}" class="mt">@csrf
    <div class="fgrid">
        <div class="field"><label for="s-user">Share with</label><select id="s-user" name="user_id" required><option value="">Choose…</option>@foreach ($shareable as $s)<option value="{{ $s->id }}">{{ $s->name }} · {{ $s->roleLabel() }}{{ $s->branch ? ' · '.$s->branch->name : '' }}</option>@endforeach</select></div>
        <div class="field"><span class="label">Access</span><label class="check"><input type="checkbox" name="can_edit" value="1"> Can also edit</label></div>
    </div>
    <button class="btn primary" type="submit">Share</button>
</form>
@endif
