@extends('layouts.plain')
@section('title', 'Sign in')
@section('content')
<h1>Sign in to HV CRM</h1>
@if (session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
<form method="post" action="{{ url('/login') }}" novalidate>
    @csrf
    <div class="field">
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus class="{{ $errors->has('email') ? 'invalid' : '' }}" aria-describedby="email-err">
        @error('email')<div class="err" id="email-err" role="alert">{{ $message }}</div>@enderror
    </div>
    <div class="field">
        <label for="password">Password</label>
        <input id="password" type="password" name="password" autocomplete="current-password" required>
    </div>
    <button class="btn primary lg block" type="submit">Sign in</button>
    <p class="help">Forgot your password? Ask your admin to set a new one.</p>
</form>
@endsection
