@extends('layouts.app')
@section('title', 'Beranda')

@section('content')
@php($hitung = $antrean->hitung())
@php($surat = $antrean->suratTerakhir())
<div class="page-head">
    <div>
        <h1>Pekerjaan hari ini</h1>
        <p class="muted">{{ \App\Support\TanggalIndonesia::denganHari(now()) }} · {{ \App\Support\Hijriah::format(now()) }}</p>
    </div>
    <form method="get" action="{{ route('pengajuan.index') }}" class="search-box" role="search">
        <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <label class="sr-only" for="cari-beranda">Cari pengajuan</label>
        <input id="cari-beranda" type="search" name="q" placeholder="Cari nomor FPA, perihal, penerima…">
    </form>
</div>

<section class="alur" aria-label="Alur kerja">
    <div class="card alur-card">
        <div class="alur-top">
            <span class="alur-step">1 · Masuk</span>
            @if($hitung['perlu'])<span class="badge warn">Perlu tindakan</span>@else<span class="badge ok">Beres</span>@endif
        </div>
        <strong class="alur-num">{{ $hitung['perlu'] }} pengajuan</strong>
        <p class="muted">Belum bernomor atau RKA belum ditulis</p>
        @if($hitung['perlu'])
            <a class="btn primary block" href="{{ route('pengajuan.index', ['status' => 'perlu']) }}">Proses sekarang</a>
        @else
            <a class="btn block" href="{{ route('pengajuan.create', ['mode' => 'dari_pdf']) }}">Proses form PDF masuk</a>
        @endif
    </div>
    <div class="card alur-card">
        <div class="alur-top">
            <span class="alur-step">2 · Diproses</span>
            <span class="badge info">Siap surat</span>
        </div>
        <strong class="alur-num">{{ \App\Support\Rupiah::format($hitung['siap_total']) }}</strong>
        <p class="muted">{{ $hitung['siap'] }} pengajuan belum masuk surat KU.02</p>
        <a @class(['btn block', 'outline' => $hitung['siap'], 'disabled' => ! $hitung['siap']]) href="{{ route('surat.create') }}">Buat surat pencairan</a>
    </div>
    <div class="card alur-card">
        <div class="alur-top">
            <span class="alur-step">3 · Diajukan</span>
            <span class="badge ok">Selesai</span>
        </div>
        @if($surat)
            <strong class="alur-num">{{ \App\Support\Rupiah::format($surat->total) }}</strong>
            <p class="muted">Surat terakhir · {{ \App\Support\TanggalIndonesia::panjang($surat->tanggal) }} · {{ count($surat->items) }} pengajuan</p>
            <a class="btn block soft" href="{{ route('surat.pdf', ['surat' => $surat, 'unduh' => 1]) }}">Unduh PDF</a>
        @else
            <strong class="alur-num">—</strong>
            <p class="muted">Belum ada surat yang dibuat di aplikasi</p>
            <a class="btn block soft" href="{{ route('surat.index') }}">Daftar surat</a>
        @endif
    </div>
</section>

<section class="card flush">
    <div class="card-bar">
        @include('pengajuan._tabs', ['rute' => 'dashboard', 'filter' => $filter])
        <div class="actions">
            @if($filter === 'siap' && $terbaru->isNotEmpty())
                <a class="btn primary small" href="{{ route('surat.create') }}">Lanjut ke surat →</a>
            @endif
            <a class="small" href="{{ route('pengajuan.index', $filter === 'semua' ? [] : ['status' => $filter]) }}">Lihat semua →</a>
        </div>
    </div>
    @include('pengajuan._table', ['list' => $terbaru, 'hapus' => true])
</section>

<div class="grid-2 top">
    <div class="card">
        <div class="card-head">
            <h3>Tanda tangan</h3>
            <form method="post" action="{{ route('ttd.refresh') }}">
                @csrf
                <button class="btn small">Ambil ulang dari Drive</button>
            </form>
        </div>
        <ul class="plain">
            @foreach(config('bendahara.penandatangan') as $key => $info)
                <li>
                    <span @class(['dot', 'on' => $ttd[$key]])></span>
                    {{ $info['nama'] }}
                    @unless($ttd[$key])<small class="muted">— belum ada</small>@endunless
                </li>
            @endforeach
        </ul>
    </div>
    <div class="card">
        <h3>Pintasan</h3>
        <ul class="plain pintasan">
            <li><a href="{{ route('uang-saku.create') }}">Form Tarik Uang Saku dari kuitansi →</a></li>
            <li><a href="{{ route('surat.create') }}">Buat Surat Permohonan Pencairan Dana →</a></li>
            <li><a href="{{ route('pengajuan.create') }}">Buat pengajuan baru →</a></li>
        </ul>
    </div>
</div>
@endsection
