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
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=16">
    <script>try { if (localStorage.getItem('sidebar') === 'tutup') document.documentElement.classList.add('side-tutup'); } catch (e) {}</script>
</head>
<body class="{{ auth()->check() ? 'meja' : 'guest' }}">
@php($pakaiSidebar = auth()->check() && ! request()->routeIs('dashboard'))
<div @class(['bingkai', 'ada-side' => $pakaiSidebar])>
@if($pakaiSidebar)
<aside class="sidebar" aria-label="Menu alat">
    <div class="side-head">
        <a class="brand" href="{{ route('dashboard') }}">
            <img src="{{ asset('img/logo-idn.png') }}" alt="IDN">
            <span class="brand-side">Bendahara <small>Solo</small></span>
        </a>
        <button type="button" class="side-tutup-btn" data-sidebar-toggle aria-label="Sembunyikan menu" title="Sembunyikan menu">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M16 10l-2 2 2 2"/></svg>
        </button>
    </div>
    <nav class="side-nav" aria-label="Menu utama">
        @foreach(collect(config('alat'))->groupBy('grup') as $grup => $daftar)
            <p class="nav-label">{{ $grup }}</p>
            @if($loop->first)
                <a href="{{ route('dashboard') }}">
                    <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
                    <span>Beranda</span>
                </a>
            @endif
            @foreach($daftar as $a)
                @php($aktif = request()->routeIs($a['route']) && collect($a['params'])->every(fn ($v, $k) => request()->query($k) === $v)
                    && ! ($a['params'] === [] && request()->query('mode') === 'dari_pdf'))
                <a href="{{ route($a['route'], $a['params']) }}" @class(['active' => $aktif])>
                    <svg class="ico" viewBox="0 0 24 24" aria-hidden="true">{!! $a['ikon'] !!}</svg>
                    <span>{{ $a['judul'] }}</span>
                </a>
            @endforeach
        @endforeach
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
@endif
<div class="kolom">
<header @class(["hero", "ringkas" => $pakaiSidebar])>
    <div class="wrap topbar-inner">
        <div class="topbar-kiri">
            @if($pakaiSidebar)
                <button type="button" class="side-toggle" data-sidebar-toggle aria-label="Sembunyikan / tampilkan menu" title="Sembunyikan / tampilkan menu">
                    <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/></svg>
                </button>
            @endif
            <a class="brand" href="{{ auth()->check() ? route('dashboard') : route('login') }}">
                <img src="{{ asset('img/logo-idn.png') }}" alt="IDN">
                <span>BENDAHARA</span>
            </a>
        </div>
        @auth
        <nav class="topnav" aria-label="Navigasi atas">
            <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Semua Alat</a>
            <a href="{{ route('pengajuan.index') }}" @class(['active' => request()->routeIs('pengajuan.index')])>Riwayat</a>
            <span class="top-user">
                @if(auth()->user()->avatar)
                    <img src="{{ auth()->user()->avatar }}" alt="" referrerpolicy="no-referrer" title="{{ auth()->user()->email }}">
                @else
                    <span class="avatar" title="{{ auth()->user()->email }}">{{ mb_substr(auth()->user()->name ?: auth()->user()->email, 0, 1) }}</span>
                @endif
                <form method="post" action="{{ route('logout') }}">@csrf<button class="keluar" title="Keluar" aria-label="Keluar">
                    <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                </button></form>
            </span>
        </nav>
        @endauth
    </div>
    @unless($pakaiSidebar)
    <div class="wrap hero-body" data-hero-body>
        <p class="kicker">Automatic Treasury System · IDN Solo</p>
    </div>
    @endunless
</header>

<div @class(['wrap', 'shell', 'tanpa-side' => ! $pakaiSidebar])>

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
</div>
<script>
// Beranda: judul & kotak cari (.alat-hero) dipindah ke area hero, seperti LPJ Maker.
(function () {
    var tujuan = document.querySelector('[data-hero-body]');
    var judul = document.querySelector('main > .alat-hero');
    if (tujuan && judul) tujuan.appendChild(judul);
})();
</script>

<footer class="kaki">
    <p>© {{ now()->format('Y') }} Bendahara IDN Boarding School Solo — proses, unduh, selesai.</p>
    <p>Photo by <a href="https://www.pexels.com/@hansmiddendorp" target="_blank" rel="noopener">hans middendorp</a> on Pexels</p>
</footer>
</div>
</div>

<script>
document.querySelectorAll('[data-toast]').forEach(function (t) {
    var tutup = function () { t.classList.add('pergi'); setTimeout(function () { t.remove(); }, 300); };
    var timer = setTimeout(tutup, parseInt(t.dataset.lama || '5000', 10));
    t.addEventListener('mouseenter', function () { clearTimeout(timer); });
    t.addEventListener('mouseleave', function () { timer = setTimeout(tutup, 2500); });
    t.querySelector('[data-toast-tutup]').addEventListener('click', tutup);
});
document.querySelectorAll('[data-sidebar-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
        var tutup = document.documentElement.classList.toggle('side-tutup');
        try { localStorage.setItem('sidebar', tutup ? 'tutup' : 'buka'); } catch (e) {}
    });
});
</script>
<script src="{{ asset('js/berkas.js') }}?v=1"></script>
@stack('scripts')
</body>
</html>
