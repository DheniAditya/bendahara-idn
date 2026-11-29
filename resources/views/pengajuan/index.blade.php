@extends('layouts.app')
@section('title', 'Pengajuan')

@section('content')
<div class="page-head">
    <h1>Pengajuan</h1>
    <div class="actions">
        <form method="get" class="search">
            <input type="search" name="q" value="{{ $q }}" placeholder="Cari perihal, nomor, nama rekening">
        </form>
        <a class="btn primary" href="{{ route('pengajuan.create') }}">+ Buat pengajuan</a>
        <a class="btn" href="{{ route('pengajuan.create', ['mode' => 'dari_pdf']) }}">Proses form PDF masuk</a>
    </div>
</div>
<div class="card">
    @include('pengajuan._table', ['list' => $list])
    <div class="pager">{{ $list->links('pagination::simple-default') }}</div>
</div>
@endsection
