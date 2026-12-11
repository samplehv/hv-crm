@php
    $u = auth()->user();
    $r = request()->route()?->getName() ?? '';
    $tab = fn ($p) => str_starts_with($r, $p) ? 'page' : 'false';
@endphp
<!DOCTYPE html>
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'My Day') · HV CRM</title>
    <link rel="icon" href="{{ asset('favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=9">
    <script src="{{ asset('js/app.js') }}?v=9" defer></script>
</head>
<body data-idle="{{ config('crm.idle_timeout_minutes') }}" class="@yield('bodyclass')"@can('create', App\Models\Project::class) data-new="{{ route('projects.create') }}"@endcan>
<a class="skip" href="#main">Skip to content</a>
<header class="topbar">
    <div class="topbar-in">
        <a class="brand" href="{{ route('dashboard') }}"><img src="{{ asset('img/hv-mark.png') }}" alt="">HV CRM</a>
        <form class="topsearch" action="{{ route('search') }}" method="post" role="search">@csrf
            <label class="sr-only" for="q-top">Search</label>
            <input id="q-top" type="search" name="q" placeholder="Search projects, clients, contacts…  ( / )" autocomplete="off" aria-describedby="recents" value="{{ request()->isMethod('post') ? request()->post('q') : '' }}">
            @php $recent = App\Support\Recent::items($u); @endphp
            @if ($recent)
            <div class="recents" id="recents" hidden>
                <div class="h">Recently viewed</div>
                @foreach ($recent as $ri)<a href="{{ $ri['url'] }}"><span class="t">{{ $ri['type'] }}</span>{{ $ri['label'] }}</a>@endforeach
            </div>
            @endif
        </form>
        <div class="top-right">
            @if ($u->branch && ! $u->isSuper())<span class="badge-view hide-sm">{{ $u->branch->name }} branch</span>@endif
            @php $unread = $u->alerts()->whereNull('read_at')->count(); @endphp
            <a class="btn round bell" href="{{ route('alerts.index') }}" aria-label="Alerts{{ $unread ? ', '.$unread.' unread' : '' }}">@include('partials.icon', ['i' => 'bell'])@if ($unread)<span class="count">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</a>
            <a class="btn round show-sm" href="{{ route('search') }}" aria-label="Search">@include('partials.icon', ['i' => 'search'])</a>
            @can('create', App\Models\Project::class)
            <details class="menu hide-sm">
                <summary class="btn primary sm">+ New</summary>
                <div class="menu-pop">
                    <a href="{{ route('projects.create') }}">Tender project</a>
                    <a href="{{ route('projects.create', ['pipeline' => 'direct']) }}">Direct project</a>
                    @can('create', App\Models\Client::class)
                    <a href="{{ route('clients.create') }}">Client</a>
                    <a href="{{ route('contacts.create') }}">Contact</a>
                    @endcan
                    <a href="{{ route('tasks.index') }}#new-task">Task</a>
                    @can('create', App\Models\ServiceTicket::class)<a href="{{ route('service.create') }}">Service ticket</a>@endcan
                </div>
            </details>
            @endcan
            <details class="menu">
                <summary class="avatar" aria-label="Account menu">{{ $u->initials() }}</summary>
                <div class="menu-pop">
                    <div class="head">{{ $u->name }}<br>{{ $u->roleLabel() }}</div>
                    <hr>
                    @if ($u->isSuper())
                        <a href="{{ route('admin.users.index') }}">Users</a>
                        <a href="{{ route('admin.roles.index') }}">Roles and permissions</a>
                        <a href="{{ route('admin.branches.index') }}">Branches</a>
                        <a href="{{ route('admin.audit.index') }}">Audit log</a>
                        <a href="{{ route('admin.data.index') }}">Data requests (DPDP)</a>
                        <hr>
                    @endif
                    <a href="{{ route('targets.index') }}">{{ $u->isSuper() || $u->hasPerm('targets.set') ? 'Targets' : 'My target' }}</a>
                    <a href="{{ route('products.index') }}">Price list</a>
                    @if ($u->hasPerm('import.data'))<a href="{{ route('import.index') }}">Import from Excel</a>@endif
                    <a href="{{ route('privacy') }}">Privacy notice</a>
                    <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form>
                </div>
            </details>
        </div>
    </div>
    <nav class="tabs" aria-label="Modules">
        <a href="{{ route('dashboard') }}" aria-current="{{ $r === 'dashboard' ? 'page' : 'false' }}">My Day</a>
        <a href="{{ route('projects.index') }}" aria-current="{{ $tab('projects') }}">Projects</a>
        <a href="{{ route('clients.index') }}" aria-current="{{ $tab('clients') }}">Clients</a>
        <a href="{{ route('contacts.index') }}" aria-current="{{ $tab('contacts') }}">Contacts</a>
        <a href="{{ route('tasks.index') }}" aria-current="{{ $tab('tasks') }}">Tasks</a>
        <a href="{{ route('approvals') }}" aria-current="{{ ($r === 'approvals' || str_starts_with($r, 'quotes')) ? 'page' : 'false' }}">Quotes &amp; approvals</a>
        <a href="{{ route('guarantees.index') }}" aria-current="{{ $tab('guarantees') }}">EMD &amp; PBG</a>
        <a href="{{ route('service.index') }}" aria-current="{{ ($tab('service') === 'page' || $tab('amc') === 'page') ? 'page' : 'false' }}">Service &amp; AMC</a>
        @if ($u->hasPerm('reports.view'))<a href="{{ route('reports.index') }}" aria-current="{{ $tab('reports') }}">Reports</a>@endif
        @if ($u->isSuper())<a href="{{ route('admin.users.index') }}" aria-current="{{ $tab('admin') }}">Admin</a>@endif
    </nav>
</header>

<main id="main">
    @if (session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())
        <div class="alert" role="alert"><strong>Please fix {{ $errors->count() === 1 ? 'this' : 'these' }}:</strong>
            <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    @yield('content')
</main>

<nav class="bottomnav" aria-label="Main">
    <a href="{{ route('dashboard') }}" aria-current="{{ $r === 'dashboard' ? 'page' : 'false' }}">@include('partials.icon', ['i' => 'home'])My Day</a>
    <a href="{{ route('projects.index') }}" aria-current="{{ $tab('projects') }}">@include('partials.icon', ['i' => 'folder'])Projects</a>
    <details class="menu">
        <summary aria-label="New"><span class="plus">+</span></summary>
        <div class="menu-pop">
            @can('create', App\Models\Project::class)
            <a href="{{ route('projects.create') }}">New tender project</a>
            <a href="{{ route('projects.create', ['pipeline' => 'direct']) }}">New direct project</a>
            @endcan
            @can('create', App\Models\Contact::class)<a href="{{ route('contacts.create') }}">New contact</a>@endcan
            <a href="{{ route('tasks.index') }}#new-task">New task</a>
            <a href="{{ route('log.create') }}">Log a call or visit</a>
            <a href="{{ route('log.create', ['type' => 'site_visit']) }}">Site check-in</a>
            @can('create', App\Models\ServiceTicket::class)<a href="{{ route('service.create') }}">New service ticket</a>@endcan
        </div>
    </details>
    <a href="{{ route('tasks.index') }}" aria-current="{{ $tab('tasks') }}">@include('partials.icon', ['i' => 'check'])Tasks</a>
    <details class="menu">
        <summary>@include('partials.icon', ['i' => 'menu'])Menu</summary>
        <div class="menu-pop">
            <a href="{{ route('clients.index') }}">Clients</a>
            <a href="{{ route('contacts.index') }}">Contacts</a>
            <a href="{{ route('approvals') }}">Quotes &amp; approvals</a>
            <a href="{{ route('guarantees.index') }}">EMD &amp; PBG</a>
            <a href="{{ route('service.index') }}">Service &amp; AMC</a>
            <a href="{{ route('products.index') }}">Price list</a>
            @if ($u->hasPerm('reports.view'))<a href="{{ route('reports.index') }}">Reports</a>@endif
            @if ($u->isSuper())<a href="{{ route('admin.users.index') }}">Admin</a>@endif
        </div>
    </details>
</nav>

@if (session('next_step'))
<dialog id="dlg-next" aria-labelledby="next-h" data-autoopen>
    <h2 id="next-h">What's next for {{ session('next_step')['name'] }}?</h2>
    <p class="muted small">Nothing else is planned on this project. Add the next follow-up so it doesn't go quiet.</p>
    <form method="post" action="{{ route('tasks.store') }}">@csrf
        <input type="hidden" name="project_id" value="{{ session('next_step')['id'] }}">
        <div class="field"><label for="next-title">Next step</label><input id="next-title" name="title" maxlength="200" required value="Follow up"></div>
        <div class="field"><label for="next-due">When</label><input id="next-due" type="date" name="due_on" value="{{ today()->addDays(3)->format('Y-m-d') }}"></div>
        <div class="btnrow"><button class="btn" type="button" data-close>Not now</button><button class="btn primary" type="submit">Add follow-up</button></div>
    </form>
</dialog>
@endif

<dialog id="dlg-peek" class="sheet" aria-labelledby="peek-h"><div class="peek-body"></div></dialog>

<dialog id="dlg-idle" aria-labelledby="idle-h">
    <h2 id="idle-h">Still there?</h2>
    <p>For security you'll be signed out in about 2 minutes.</p>
    <div class="btnrow"><button class="btn primary" id="idle-stay" type="button">Stay signed in</button></div>
</dialog>
</body>
</html>
