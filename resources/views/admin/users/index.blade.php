@extends('layouts.app')
@section('title', 'Users')
@section('content')
@include('admin.nav')
<div class="page-head"><div><h1>Users</h1><div class="muted">New staff start inactive until you switch them on. Admins and directors confirm new devices with an emailed code.</div></div>
    <div class="actions"><a class="btn primary sm" href="{{ route('admin.users.create') }}">+ Add user</a></div></div>
<div class="card flat"><div class="table-wrap"><table class="t cards">
    <thead><tr><th>Name</th><th>Role</th><th>Branch</th><th>Email</th><th>Last sign-in</th><th>Status</th></tr></thead>
    <tbody>@foreach ($users as $x)
        <tr><td><a href="{{ route('admin.users.edit', $x) }}"><strong>{{ $x->name }}</strong></a></td><td data-l="Role">{{ $x->roleLabel() }}</td><td data-l="Branch">{{ $x->branch?->name ?? 'All' }}</td>
            <td data-l="Email">{{ $x->email }}</td><td data-l="Last sign-in">{{ $x->last_login_at?->diffForHumans() ?? 'Never' }}</td>
            <td><span class="badge {{ $x->is_active ? 'ok' : 'outline' }}">{{ $x->is_active ? 'Active' : 'Inactive' }}</span></td></tr>
    @endforeach</tbody></table></div></div>
@endsection
