@php $cats = config('crm.documents.categories'); @endphp
<ul class="list">
    @forelse ($documents as $d)
        <li>
            <span class="badge">{{ $cats[$d->category] ?? $d->category }}</span>
            <div class="main"><a class="t" href="{{ route('documents.download', $d) }}">{{ $d->original_name }}</a>
                <span class="m">{{ $d->sizeLabel() }} · {{ $d->uploader?->name }} · {{ $d->created_at->format('d M Y') }}</span></div>
            @if (auth()->user()->isSuper())
            <form method="post" action="{{ route('documents.destroy', $d) }}" data-confirm="Remove {{ $d->original_name }}? It stays in the audit trail.">@csrf @method('DELETE')<button class="btn sm" type="submit">Remove</button></form>
            @endif
        </li>
    @empty<li class="empty">No documents yet. Upload the tender document, BOQ, drawings and PO here.</li>@endforelse
</ul>
@if ($canEdit)
<form method="post" action="{{ route('documents.store', $p) }}" enctype="multipart/form-data" class="mt">@csrf
    <div class="fgrid three">
        <div class="field"><label for="d-cat">Type</label><select id="d-cat" name="category" required>@foreach ($cats as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="d-files">Files (up to 10)</label><input id="d-files" type="file" name="files[]" multiple required accept="{{ collect(config('crm.documents.extensions'))->map(fn ($e) => '.'.$e)->implode(',') }}"></div>
    </div>
    <p class="muted">PDF, Excel, Word, images or DWG, up to {{ config('crm.documents.max_kb') / 1024 }} MB each. Only the director or admin can remove a file.</p>
    <button class="btn" type="submit">Upload</button>
</form>
@endif
