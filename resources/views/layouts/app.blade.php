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
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=4">
</head>
<body class="{{ auth()->check() ? 'meja' : 'guest' }}">
@auth
@php($hitung = $antrean->hitung())
<div class="shell">
<aside class="sidebar">
    <a class="brand" href="{{ route('dashboard') }}">
        <img src="{{ asset('img/logo-idn.png') }}" alt="IDN">
        <span>Bendahara <small>Solo</small></span>
    </a>
    <nav class="side-nav" aria-label="Menu utama">
        <p class="nav-label">Alur kerja</p>
        <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
            <span>Beranda</span>
        </a>
        <a href="{{ route('pengajuan.index') }}" @class(['active' => request()->routeIs('pengajuan.*')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
            <span>1 · Pengajuan</span>
            @if($hitung['perlu'])<span class="count hot" title="Perlu tindakan">{{ $hitung['perlu'] }}</span>@endif
        </a>
        <a href="{{ route('surat.index') }}" @class(['active' => request()->routeIs('surat.*')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
            <span>2 · Surat Pencairan</span>
            @if($hitung['siap'])<span class="count" title="Siap masuk surat">{{ $hitung['siap'] }}</span>@endif
        </a>
        <a href="{{ route('uang-saku.create') }}" @class(['active' => request()->routeIs('uang-saku.*')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>
            <span>Uang Saku</span>
        </a>
        <p class="nav-label">Pintasan</p>
        <a href="{{ route('pengajuan.create', ['mode' => 'dari_pdf']) }}">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V3M7 8l5-5 5 5"/><path d="M5 15v4a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4"/></svg>
            <span>Proses form PDF masuk</span>
        </a>
        <a href="{{ route('pengajuan.create') }}">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            <span>Buat pengajuan baru</span>
        </a>
    </nav>
    <div class="side-user">
        @if(auth()->user()->avatar)
            <img src="{{ auth()->user()->avatar }}" alt="" referrerpolicy="no-referrer">
        @else
            <span class="avatar">{{ mb_substr(auth()->user()->name ?: auth()->user()->email, 0, 1) }}</span>
        @endif
        <div class="who">
            <strong>{{ auth()->user()->name }}</strong>
            <span>{{ auth()->user()->email }}</span>
        </div>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="keluar" title="Keluar" aria-label="Keluar">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
        </button></form>
    </div>
</aside>
<div class="shell-main">
@endauth

<main class="container">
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

@auth
</div>
</div>
@endauth
@stack('scripts')
</body>
</html>
