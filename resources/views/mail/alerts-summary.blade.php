Good morning {{ $user->name }},

@foreach ($alerts as $a)
- {{ $a->title }}{{ $a->detail ? ' ('.$a->detail.')' : '' }}
@endforeach

See them all in the CRM: {{ route('alerts.index') }}
