@php $f = $p->forecast(); $ns = $p->nextStep(); $drag = ($board ?? false) && auth()->user()->can('update', $p); @endphp
<a class="pcard {{ $f === 'Commit' ? 'commit' : ($f === 'Best Case' ? 'best' : '') }}" href="{{ route('projects.show', $p) }}" data-peek="{{ route('projects.peek', $p) }}"@if ($drag) draggable="true" data-move="{{ route('projects.stage', $p) }}"@endif>
    <div class="n">@if ($ns)<span class="dot {{ $ns['state'] }}" title="{{ $ns['label'] }}"><span class="sr-only">{{ $ns['label'] }}.</span></span>@endif{{ $p->name }}</div>
    <div class="c">{{ $p->client?->name ?? 'No client' }} · {{ $p->stageLabel() }}</div>
    <div class="row">
        <span class="val">@moneyShort($p->displayValue())</span>
        @include('partials.stage-badge', ['p' => $p])
        @if ($p->isStale())<span class="badge warn">Stale</span>@endif
        @if ($p->owner)<span class="avatar sm grey" title="{{ $p->owner->name }}">{{ $p->owner->initials() }}</span>@endif
    </div>
    @if ($p->bid_due && $p->isOpen())<div class="row">@include('partials.due', ['date' => $p->bid_due, 'label' => 'Bid due'])</div>@endif
    @if ($ns && $ns['state'] === 'none')<div class="nostep">No next step planned</div>@endif
</a>
