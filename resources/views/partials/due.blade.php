@if ($date)
@php $d = (int) today()->diffInDays($date, false); @endphp
<span class="{{ $d < 0 ? 'badge bad' : ($d <= 3 ? 'badge warn' : 'badge') }}">{{ $label ?? 'Due' }} {{ $date->format('d M') }} · {{ $d < 0 ? 'overdue '.abs($d).' d' : ($d === 0 ? 'today' : 'in '.$d.' d') }}</span>
@endif
