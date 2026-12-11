@extends('layouts.plain')
@section('title', 'Not found')
@section('content')
<h1>We couldn't find that page</h1>
<p><a class="btn" href="{{ url('/') }}">Go to My Day</a></p>
@endsection
