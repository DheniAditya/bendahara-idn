<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Bendahara') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=1">
</head>
<body>
@auth
<header class="topbar">
    <a class="brand" href="{{ route('dashboard') }}">
        <span class="brand-mark">B</span>
        <span>Bendahara <small>IDN Solo</small></span>
    </a>
    <nav>
        <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Beranda</a>
        <a href="{{ route('pengajuan.index') }}" @class(['active' => request()->routeIs('pengajuan.*')])>Pengajuan</a>
        <span class="nav-soon" title="Tahap 2">Surat Pencairan</span>
        <span class="nav-soon" title="Tahap 3">Uang Saku</span>
    </nav>
    <div class="user">
        @if(auth()->user()->avatar)
            <img src="{{ auth()->user()->avatar }}" alt="" referrerpolicy="no-referrer">
        @endif
        <span>{{ auth()->user()->email }}</span>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="link">Keluar</button></form>
    </div>
</header>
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
@stack('scripts')
</body>
</html>
