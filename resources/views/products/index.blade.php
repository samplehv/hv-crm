@extends('layouts.app')
@section('title', 'Price list')
@section('content')
<div class="page-head"><div><h1>Price list</h1><div class="muted">Pick these items straight into a quote. Rates exclude GST.</div></div>
    <div class="actions">@if ($canEdit)<a class="btn primary sm" href="{{ route('products.create') }}">+ Add item</a>@endif</div></div>
<nav class="chips">
    <a class="chip" aria-current="{{ empty($f['section']) ? 'true' : 'false' }}" href="{{ route('products.index') }}">All</a>
    @foreach (config('crm.quote_sections') as $s)<a class="chip" aria-current="{{ ($f['section'] ?? null) === $s ? 'true' : 'false' }}" href="{{ route('products.index', ['section' => $s]) }}">{{ $s }}</a>@endforeach
</nav>
<div class="card flat mt"><div class="table-wrap"><table class="t cards">
    <thead><tr><th>Item</th><th>Make</th><th>Section</th><th>HSN</th><th>Unit</th><th class="r">Rate</th>@if ($canSeeCost)<th class="r">Cost</th>@endif<th class="r">GST</th>@if ($canEdit)<th></th>@endif</tr></thead>
    <tbody>@forelse ($products as $p)
        <tr><td><strong>{{ $p->name }}</strong>@if ($p->code)<span class="muted small"> · {{ $p->code }}</span>@endif @if (! $p->active)<span class="badge">Hidden</span>@endif</td>
            <td data-l="Make">{{ $p->make }}</td><td data-l="Section">{{ $p->section }}</td><td data-l="HSN">{{ $p->hsn }}</td><td data-l="Unit">{{ $p->unit }}</td>
            <td class="r num" data-l="Rate">@money($p->rate)</td>@if ($canSeeCost)<td class="r num" data-l="Cost">@money($p->cost)</td>@endif
            <td class="r" data-l="GST">{{ (int) $p->gst_pct }}%</td>
            @if ($canEdit)<td><a class="btn sm" href="{{ route('products.edit', $p) }}">Edit</a></td>@endif</tr>
    @empty<tr><td colspan="9" class="empty">No items yet.</td></tr>@endforelse</tbody>
</table></div></div>
{{ $products->links() }}
@endsection
