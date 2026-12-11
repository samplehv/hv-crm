@if ($canEdit)
<details class="composer"><summary class="btn sm">+ Log a call, visit or note</summary><div class="mt">@include('projects.partials.log-form')</div></details>
@endif
<ul class="timeline mt">
    @forelse ($activities as $a)
        <li class="{{ $a->isSystem() ? 'sys' : '' }}">
            <span class="ic" aria-hidden="true">{{ mb_strtoupper(mb_substr($a->type === 'whatsapp' ? 'W' : $a->typeLabel(), 0, 1)) }}</span>
            <div>
                <div class="meta"><strong>{{ $a->user?->name ?? 'System' }}</strong> · {{ $a->isSystem() ? ($a->type === 'approval' ? 'Approval' : 'Stage') : $a->typeLabel() }}@if ($a->outcome) · {{ $a->outcome }}@endif · <time datetime="{{ $a->created_at->toIso8601String() }}" title="{{ $a->created_at->format('d M Y, g:i a') }}">{{ $a->created_at->diffForHumans() }}</time></div>
                @if ($a->body)<div class="body">{{ $a->body }}</div>@endif
                @if ($a->lat && $a->lng)<a class="small" href="https://www.google.com/maps?q={{ $a->lat }},{{ $a->lng }}" target="_blank" rel="noopener noreferrer">Open location in Google Maps</a>@endif
            </div>
        </li>
    @empty
        <li class="empty">No activity yet. Log the first call or site visit.</li>
    @endforelse
</ul>
