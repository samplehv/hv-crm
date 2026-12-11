@extends('layouts.plain')
@section('title', 'Enter your code')
@section('content')
<h1>Check your email</h1>
@if (session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
<p class="muted">We sent a 6-digit code to {{ $masked }}. It works for {{ config('crm.login_code_minutes') }} minutes.</p>
<form method="post" action="{{ route('login.code') }}">
    @csrf
    <div class="field">
        <label for="code">Sign-in code</label>
        <input id="code" class="code {{ $errors->has('code') ? 'invalid' : '' }}" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" required autofocus>
        @error('code')<div class="err" role="alert">{{ $message }}</div>@enderror
    </div>
    <label class="check"><input type="checkbox" name="trust" value="1"> Trust this device for {{ config('crm.trusted_device_days') }} days</label>
    <button class="btn primary lg block" type="submit">Continue</button>
</form>
<form method="post" action="{{ route('login.code.resend') }}" class="btnrow">@csrf<button class="btn ghost" type="submit" data-keep>Send a new code</button></form>
<form method="post" action="{{ route('logout') }}">@csrf<button class="btn ghost" type="submit">Use a different account</button></form>
@endsection
