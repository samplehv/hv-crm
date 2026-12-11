@extends('layouts.app')
@section('title', $u->exists ? 'Edit user' : 'Add user')
@section('content')
@include('admin.nav')
<div class="page-head"><h1>{{ $u->exists ? $u->name : 'Add user' }}</h1></div>
<form method="post" action="{{ $u->exists ? route('admin.users.update', $u) : route('admin.users.store') }}" class="card" novalidate>@csrf @if ($u->exists) @method('put') @endif
    <div class="fgrid">
        <div class="field"><label for="name">Name <span class="req">*</span></label><input id="name" name="name" value="{{ old('name', $u->name) }}" required maxlength="120"></div>
        <div class="field"><label for="email">Work email <span class="req">*</span></label><input id="email" type="email" name="email" value="{{ old('email', $u->email) }}" required maxlength="190"><div class="help">For admin and director this must be a personal inbox only they read: it receives the sign-in code.</div></div>
        <div class="field"><label for="phone">Mobile</label><input id="phone" type="tel" name="phone" value="{{ old('phone', $u->phone) }}" maxlength="20"></div>
        <div class="field"><label for="role">Role</label><select id="role" name="role">@foreach (config('crm.roles') as $k => $l)<option value="{{ $k }}" @selected(old('role', $u->role) === $k)>{{ $l }}</option>@endforeach</select>
            <div class="help">Admin and director can do everything. What managers and engineers can do is set on <a href="{{ route('admin.roles.index') }}">Roles and permissions</a>.</div></div>
        <div class="field"><label for="branch_id">Branch</label><select id="branch_id" name="branch_id"><option value="">None (all branches)</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected((int) old('branch_id', $u->branch_id) === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        <div class="field"><span class="label">Status</span><label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $u->is_active))> Active (can sign in)</label></div>
        @unless ($u->exists)
        <div class="field"><label for="password">Temporary password <span class="req">*</span></label><input id="password" type="password" name="password" autocomplete="new-password" required minlength="12"><div class="help">At least 12 characters. Tell them in person or by phone.</div></div>
        <div class="field"><label for="password_confirmation">Repeat password</label><input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required></div>
        @endunless
    </div>
    <div class="formbar"><a class="btn" href="{{ route('admin.users.index') }}">Cancel</a><button class="btn primary" type="submit">Save</button></div>
</form>
@if ($u->exists)
<div class="grid g2 mt">
    <form method="post" action="{{ route('admin.users.password', $u) }}" class="card">@csrf
        <div class="card-h"><h2>Set a new password</h2></div>
        <div class="field"><label for="np">New password</label><input id="np" type="password" name="password" autocomplete="new-password" required minlength="12"></div>
        <div class="field"><label for="np2">Repeat</label><input id="np2" type="password" name="password_confirmation" autocomplete="new-password" required></div>
        <button class="btn" type="submit">Set password and sign them out</button>
    </form>
    <form method="post" action="{{ route('admin.users.devices', $u) }}" class="card" data-confirm="Forget all trusted devices for {{ $u->name }}?">@csrf
        <div class="card-h"><h2>Trusted devices</h2></div>
        <p class="muted">{{ $devices ?? 0 }} device(s) skip the email code for now.</p>
        <button class="btn" type="submit">Forget all devices</button>
    </form>
</div>
@endif
@endsection
