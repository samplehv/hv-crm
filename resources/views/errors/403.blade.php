@extends('layouts.plain')
@section('title', 'No access')
@section('content')
<h1>You don't have access to this</h1>
<p class="muted">Ask your sales manager or admin if you need it.</p>
<p><a class="btn" href="{{ url('/') }}">Go to My Day</a></p>
@endsection
