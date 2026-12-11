<nav class="chips" aria-label="Admin">
    @foreach (['admin.users' => 'Users', 'admin.roles' => 'Roles and permissions', 'admin.branches' => 'Branches', 'admin.audit' => 'Audit log', 'admin.data' => 'Data requests', 'admin.duplicates' => 'Duplicates'] as $rn => $l)
        <a class="chip" aria-current="{{ str_starts_with(request()->route()->getName(), $rn) ? 'true' : 'false' }}" href="{{ route($rn.'.index') }}">{{ $l }}</a>
    @endforeach
</nav>
<div class="mt"></div>
