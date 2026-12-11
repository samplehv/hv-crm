<!DOCTYPE html>
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · HV CRM</title>
    <link rel="icon" href="{{ asset('favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=8">
    <script src="{{ asset('js/app.js') }}?v=8" defer></script>
</head>
<body>
<main class="auth" id="main">
    <div class="card">
        <img class="logo" src="{{ asset('img/hv-logo.jpg') }}" alt="HV Airconditioning Systems Pvt. Ltd.">
        @yield('content')
        <p class="foot">HV Airconditioning Systems Pvt. Ltd. · <a href="{{ route('privacy') }}">Privacy notice</a></p>
    </div>
</main>
</body>
</html>
