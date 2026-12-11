@extends('layouts.app')
@section('title', 'Roles and permissions')
@section('content')
@include('admin.nav')
<div class="page-head"><div><h1>Roles and permissions</h1><div class="muted">Admin and director always have every permission. Set what sales managers and engineers can do here. To give one person access to one project, use the project's Access tab.</div></div></div>
<form method="post" action="{{ route('admin.roles.update') }}" class="card">@csrf @method('put')
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Permission</th>@foreach ($roles as $r)<th>{{ config('crm.roles')[$r] }}</th>@endforeach</tr></thead>
        <tbody>
            <tr><td>Records they see</td>@foreach ($roles as $r)<td><select name="scope[{{ $r }}]" aria-label="{{ config('crm.roles')[$r] }} records">@foreach (config('crm.scopes') as $k => $l)<option value="{{ $k }}" @selected(($matrix[$r]['scope'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></td>@endforeach</tr>
            @foreach (config('crm.permissions') as $perm => $def)@if ($perm !== 'scope')
            <tr><td>{{ $def['label'] }}</td>@foreach ($roles as $r)<td><label class="check"><input type="checkbox" name="perm[{{ $r }}][{{ $perm }}]" value="1" @checked($matrix[$r][$perm] ?? false)><span class="sr-only">{{ config('crm.roles')[$r] }}: {{ $def['label'] }}</span></label></td>@endforeach</tr>
            @endif @endforeach
        </tbody>
    </table></div>
    <div class="formbar"><button class="btn primary" type="submit">Save</button></div>
</form>
@endsection
