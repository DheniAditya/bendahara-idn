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

@include('_agenda')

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
            @if($hitung['cair'])<span class="badge warn">Perlu transfer</span>@else<span class="badge info">Tunggu cair</span>@endif
        </div>
        <strong class="alur-num">{{ $hitung['surat'] + $hitung['cair'] }} pengajuan</strong>
        <p class="muted">
            {{ $hitung['surat'] }} menunggu dana cair · {{ $hitung['cair'] }} sudah cair, belum ditransfer
            @if($surat)<br>Surat terakhir: <a href="{{ route('surat.show', $surat) }}">{{ \App\Support\TanggalIndonesia::panjang($surat->tanggal) }}</a>@endif
        </p>
        <a @class(['btn block', 'outline' => $hitung['cair'], 'soft' => ! $hitung['cair']]) href="{{ route('pengajuan.index', ['status' => $hitung['cair'] ? 'cair' : 'surat']) }}">{{ $hitung['cair'] ? 'Tandai sudah ditransfer' : 'Lihat yang diajukan' }}</a>
    </div>
    <div class="card alur-card">
        <div class="alur-top">
            <span class="alur-step">4 · LPJ</span>
            @if($hitung['lpj_masuk'])<span class="badge warn">Perlu review</span>@elseif($hitung['lpj'])<span class="badge info">Tagih LPJ</span>@else<span class="badge ok">Beres</span>@endif
        </div>
        <strong class="alur-num">{{ $hitung['lpj'] }} belum selesai</strong>
        <p class="muted">{{ $hitung['lpj'] - $hitung['lpj_masuk'] }} LPJ belum masuk · {{ $hitung['lpj_masuk'] }} LPJ masuk, perlu review</p>
        <a @class(['btn block', 'outline' => $hitung['lpj'], 'soft' => ! $hitung['lpj']]) href="{{ route('pengajuan.index', ['status' => 'lpj']) }}">Lihat daftar LPJ</a>
    </div>
</section>

<section class="card flush">
    <div class="card-bar">
        @include('pengajuan._tabs', ['rute' => 'dashboard', 'filter' => $filter])
        <div class="actions">
            <a class="small" href="{{ route('pengajuan.index', $filter === 'semua' ? [] : ['status' => $filter]) }}">Lihat semua →</a>
        </div>
    </div>
    @include('pengajuan._table', ['list' => $terbaru])
</section>

<div class="card pintasan-bar">
    <h3>Pintasan</h3>
    <a href="{{ route('uang-saku.create') }}">Form Tarik Uang Saku dari kuitansi →</a>
    <a href="{{ route('surat.create') }}">Buat Surat Permohonan Pencairan Dana →</a>
    <a href="{{ route('pengajuan.create') }}">Buat pengajuan baru →</a>
</div>
@endsection
