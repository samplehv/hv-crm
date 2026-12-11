@extends('layouts.plain')
@section('title', 'Page expired')
@section('content')
<h1>This page expired</h1>
<p class="muted">For security, forms expire after a while. Go back, refresh, and try again.</p>
<p><a class="btn" href="{{ url('/') }}">Go to My Day</a></p>
@endsection
