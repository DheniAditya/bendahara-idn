<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#08254F">
    <title>@yield('title', 'Bendahara') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" type="image/png" sizes="32x32">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=7">
</head>
<body class="{{ auth()->check() ? 'meja' : 'guest' }}">
@auth
<header class="topbar">
    <div class="topbar-in">
        <a class="brand" href="{{ route('dashboard') }}">
            <img src="{{ asset('img/logo-idn.png') }}" alt="IDN">
            <span>Bendahara <small>Solo</small></span>
        </a>
        @unless(request()->routeIs('dashboard'))
            <a class="semua-alat" href="{{ route('dashboard') }}">
                <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
                <span>Semua alat</span>
            </a>
        @endunless
        <div class="top-user">
            @if(auth()->user()->avatar)
                <img src="{{ auth()->user()->avatar }}" alt="" referrerpolicy="no-referrer" title="{{ auth()->user()->email }}">
            @else
                <span class="avatar" title="{{ auth()->user()->email }}">{{ mb_substr(auth()->user()->name ?: auth()->user()->email, 0, 1) }}</span>
            @endif
            <form method="post" action="{{ route('logout') }}">@csrf<button class="keluar" title="Keluar" aria-label="Keluar">
                <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
            </button></form>
        </div>
    </div>
</header>
@endauth

<main class="container">
    @if(session('success'))
        <div class="toast" role="status" data-toast data-lama="{{ session('undo') ? 9000 : 5000 }}">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
            <span>{{ session('success') }}</span>
            @if(session('undo'))
                <form method="post" action="{{ session('undo') }}">@csrf<button class="toast-undo">Batalkan</button></form>
            @endif
            <button type="button" class="toast-tutup" aria-label="Tutup" data-toast-tutup>×</button>
        </div>
    @endif
    @if(session('error'))
        <div class="flash err">{{ session('error') }}</div>
    @endif
    @if(session('catatan'))
        <div class="flash warn">
            <strong>Catatan:</strong>
            <ul>@foreach(session('catatan') as $c)<li>{{ $c }}</li>@endforeach</ul>
        </div>
    @endif
    @if($errors->any())
        <div class="flash err">
            <strong>Periksa lagi isian berikut:</strong>
            <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    @yield('content')
</main>

<script>
document.querySelectorAll('[data-toast]').forEach(function (t) {
    var tutup = function () { t.classList.add('pergi'); setTimeout(function () { t.remove(); }, 300); };
    var timer = setTimeout(tutup, parseInt(t.dataset.lama || '5000', 10));
    t.addEventListener('mouseenter', function () { clearTimeout(timer); });
    t.addEventListener('mouseleave', function () { timer = setTimeout(tutup, 2500); });
    t.querySelector('[data-toast-tutup]').addEventListener('click', tutup);
});
</script>
@stack('scripts')
</body>
</html>
