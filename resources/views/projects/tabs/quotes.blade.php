@if ($quotes->isEmpty())
    <p class="empty">No BOQ yet. Start R0 from here.</p>
@else
<ul class="list">
    @foreach ($quotes as $q)
        @php $t = $q->totals(); @endphp
        <li><div class="main"><a class="t" href="{{ route('quotes.show', $q) }}">BOQ {{ $q->label() }}</a>
            <span class="m">{{ $q->items->count() }} lines · discount {{ rtrim(rtrim(number_format($q->discount_pct, 2), '0'), '.') }}% · {{ $q->created_at->format('d M Y') }}</span></div>
            <div class="r"><div class="num">@moneyShort($t['total'])</div>
                <span class="badge {{ match ($q->status) { 'approved', 'sent' => 'ok', 'pending' => 'warn', 'rejected' => 'bad', default => '' } }}">{{ App\Models\Quote::STATUS[$q->status] }}</span></div></li>
    @endforeach
</ul>
@endif
@if ($canEdit)
<form method="post" action="{{ route('quotes.store', $p) }}" class="mt">@csrf<button class="btn primary" type="submit">{{ $quotes->isEmpty() ? 'Start BOQ R0' : 'Create R'.($quotes->first()->revision + 1).' from R'.$quotes->first()->revision }}</button></form>
@endif
