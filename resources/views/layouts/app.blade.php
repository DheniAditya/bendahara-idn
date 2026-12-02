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
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=6">
    <script>try { if (localStorage.getItem('sidebar') === 'tutup') document.documentElement.classList.add('side-tutup'); } catch (e) {}</script>
</head>
<body class="{{ auth()->check() ? 'meja' : 'guest' }}">
@auth
@php($hitung = $antrean->hitung())
<div class="shell">
<aside class="sidebar">
    <div class="side-head">
        <a class="brand" href="{{ route('dashboard') }}">
            <img src="{{ asset('img/logo-idn.png') }}" alt="IDN">
            <span>Bendahara <small>Solo</small></span>
        </a>
        <button type="button" class="side-toggle" data-sidebar-toggle aria-label="Sembunyikan menu" title="Sembunyikan menu">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M16 10l-2 2 2 2"/></svg>
        </button>
    </div>
    <nav class="side-nav" aria-label="Menu utama">
        <p class="nav-label">Alur kerja</p>
        <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
            <span>Beranda</span>
        </a>
        <a href="{{ route('pengajuan.index') }}" @class(['active' => request()->routeIs('pengajuan.*')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
            <span>Pengajuan</span>
            @if($hitung['perlu'])<span class="count hot" title="Perlu tindakan">{{ $hitung['perlu'] }}</span>@endif
        </a>
        <a href="{{ route('surat.index') }}" @class(['active' => request()->routeIs('surat.*')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
            <span>Surat Pencairan</span>
            @if($hitung['siap'])<span class="count" title="Siap masuk surat">{{ $hitung['siap'] }}</span>@endif
        </a>
        <a href="{{ route('uang-saku.create') }}" @class(['active' => request()->routeIs('uang-saku.*')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>
            <span>Pengajuan Uang Saku</span>
        </a>
        <a href="{{ route('tunjangan.create') }}" @class(['active' => request()->routeIs('tunjangan.*')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-4.4-9.3-9A5 5 0 0 1 12 6a5 5 0 0 1 9.3 6c-2.3 4.6-9.3 9-9.3 9z"/></svg>
            <span>Pengajuan Tunjangan</span>
        </a>
        <a href="{{ route('reimburse.create') }}" @class(['active' => request()->routeIs('reimburse.*')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 3h16v18l-3-2-2 2-3-2-3 2-2-2-3 2z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>
            <span>Pengajuan Reimburse</span>
        </a>
        <p class="nav-label">Data</p>
        <a href="{{ route('lembar.nomor') }}" @class(['active' => request()->routeIs('lembar.nomor')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18"/></svg>
            <span>No Pengajuan</span>
        </a>
        <a href="{{ route('lembar.rka') }}" @class(['active' => request()->routeIs('lembar.rka')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>
            <span>No RKA</span>
        </a>
        <p class="nav-label">Pengaturan</p>
        <a href="{{ route('pengaturan.ttd') }}" @class(['active' => request()->routeIs('pengaturan.ttd*')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 17c3-1 4-6 6-6s1 5 3 5 2-3 4-3 2 2 5 2"/><path d="M3 21h18"/></svg>
            <span>Tanda Tangan</span>
        </a>
        <a href="{{ route('pengaturan.rekening') }}" @class(['active' => request()->routeIs('pengaturan.rekening*')])>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10 12 4l9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 21h18"/></svg>
            <span>Rekening Tujuan</span>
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
    @auth
    {{-- Tombol tampilkan menu: dipindah (JS) ke baris judul halaman agar sejajar dengan judul. --}}
    <button type="button" class="side-open" data-sidebar-toggle aria-label="Tampilkan menu" title="Tampilkan menu">
        <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M14 10l2 2-2 2"/></svg>
    </button>
    @endauth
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

@auth
</div>
</div>
@endauth
<script>
document.querySelectorAll('[data-toast]').forEach(function (t) {
    var tutup = function () { t.classList.add('pergi'); setTimeout(function () { t.remove(); }, 300); };
    var timer = setTimeout(tutup, parseInt(t.dataset.lama || '5000', 10));
    t.addEventListener('mouseenter', function () { clearTimeout(timer); });
    t.addEventListener('mouseleave', function () { timer = setTimeout(tutup, 2500); });
    t.querySelector('[data-toast-tutup]').addEventListener('click', tutup);
});
(function () {
    var tombol = document.querySelector('.side-open');
    var judul = document.querySelector('.page-head h1');
    if (!tombol || !judul) return;
    var baris = document.createElement('div');
    baris.className = 'judul-baris';
    judul.parentNode.insertBefore(baris, judul);
    baris.appendChild(tombol);
    baris.appendChild(judul);
})();
document.querySelectorAll('[data-sidebar-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
        var tutup = document.documentElement.classList.toggle('side-tutup');
        try { localStorage.setItem('sidebar', tutup ? 'tutup' : 'buka'); } catch (e) {}
    });
});
</script>
@stack('scripts')
</body>
</html>
