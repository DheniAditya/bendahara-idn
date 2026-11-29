<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0b2246">
    <title>@yield('title', 'Bendahara') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('img/favicon-32.png') }}" type="image/png" sizes="32x32">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=2">
</head>
<body @class(['is-guest' => ! auth()->check()])>
<div class="hero">
    <header class="topbar">
        <div class="wrap topbar-inner">
            <a class="brand" href="{{ auth()->check() ? route('dashboard') : route('login') }}">
                <img src="{{ asset('img/logo-idn.png') }}" alt="Logo IDN">
                <span>BENDAHARA</span>
            </a>
            @auth
            <nav class="topnav">
                <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Beranda</a>
                <a href="{{ route('pengajuan.index') }}" @class(['active' => request()->routeIs('pengajuan.*')])>Pengajuan</a>
                <span class="soon" title="Tahap 2">Surat Pencairan</span>
                <span class="soon" title="Tahap 3">Uang Saku</span>
            </nav>
            <div class="user">
                @if(auth()->user()->avatar)
                    <img src="{{ auth()->user()->avatar }}" alt="" referrerpolicy="no-referrer">
                @endif
                <span class="user-email">{{ auth()->user()->email }}</span>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="user-out">Keluar</button></form>
            </div>
            @endauth
        </div>
    </header>

    <section class="wrap hero-body">
        @hasSection('hero')
            @yield('hero')
        @else
            <p class="kicker">IDN Boarding School Solo</p>
            <h1 class="hero-title">@yield('title', 'Bendahara')</h1>
        @endif
    </section>
</div>

<main class="wrap main">
    @if(session('success'))
        <div class="flash ok">{{ session('success') }}</div>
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

<footer class="footer">
    <p>Bendahara IDN Boarding School Solo · aplikasi lokal</p>
</footer>
@stack('scripts')
</body>
</html>
