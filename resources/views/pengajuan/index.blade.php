@extends('layouts.app')
@section('title', 'Pengajuan')

@section('hero')
    <div class="hero-row">
        <div>
            <p class="kicker">Pengajuan dana</p>
            <h1 class="hero-title">Daftar pengajuan</h1>
        </div>
        <div class="hero-actions">
            <a class="btn primary" href="{{ route('pengajuan.create') }}">+ Buat pengajuan</a>
            <a class="btn glass" href="{{ route('pengajuan.create', ['mode' => 'dari_pdf']) }}">Proses form PDF masuk</a>
        </div>
    </div>
@endsection

@section('content')
<div class="card">
    <div class="card-head">
        <h3>{{ $q !== '' ? 'Hasil pencarian "'.$q.'"' : 'Semua pengajuan' }}</h3>
        <form method="get" class="search">
            <input type="search" name="q" value="{{ $q }}" placeholder="Cari perihal, nomor, nama rekening">
        </form>
    </div>
    @include('pengajuan._table', ['list' => $list])
    <div class="pager">{{ $list->links('pagination::simple-default') }}</div>
</div>
@endsection
