@extends('layouts.app')
@section('title', 'Branches')
@section('content')
@include('admin.nav')
<div class="page-head"><h1>Branches</h1></div>
<div class="grid g2">
    <div class="card"><ul class="list">@forelse ($branches as $b)<li><div class="main"><span class="t">{{ $b->name }}</span><span class="m">{{ $b->city }}</span></div><div class="r">{{ $b->users_count }} {{ Str::plural('user', $b->users_count) }}</div></li>@empty<li class="empty">No branches yet.</li>@endforelse</ul></div>
    <form method="post" action="{{ route('admin.branches.store') }}" class="card">@csrf
        <div class="card-h"><h2>Add a branch</h2></div>
        <div class="field"><label for="bn">Name</label><input id="bn" name="name" required maxlength="80"></div>
        <div class="field"><label for="bc">City</label><input id="bc" name="city" maxlength="80"></div>
        <button class="btn primary" type="submit">Add</button>
    </form>
</div>
@endsection
