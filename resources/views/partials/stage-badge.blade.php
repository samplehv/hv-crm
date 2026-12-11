@php $f = $p->forecast(); @endphp
<span class="badge {{ match ($f) { 'Commit' => 'solid', 'Best Case' => 'brand', 'Closed' => 'ok', 'Omitted' => 'outline', default => 'outline' } }}">{{ $f === 'Omitted' ? 'Lost' : $f }}</span>
