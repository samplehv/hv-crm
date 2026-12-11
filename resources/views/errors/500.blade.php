@extends('layouts.plain')
@section('title', 'Something went wrong')
@section('content')
<h1>Something went wrong</h1>
<p class="muted">Please try again. If it keeps happening, tell your admin the time it happened.</p>
<p><a class="btn" href="{{ url('/') }}">Try again</a></p>
@endsection
