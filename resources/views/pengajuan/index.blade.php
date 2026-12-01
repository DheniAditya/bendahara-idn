@extends('layouts.app')
@section('title', 'Pengajuan')

@section('content')
<div class="page-head">
    <div>
        <h1>Pengajuan</h1>
        <p class="muted">Semua form pengajuan dana, terbaru di atas.</p>
    </div>
    <div class="actions">
        <form method="get" class="search-box" role="search">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <label class="sr-only" for="cari-pengajuan">Cari pengajuan</label>
            <input id="cari-pengajuan" type="search" name="q" value="{{ $q }}" placeholder="Cari nomor FPA, perihal, penerima…">
            @if($filter !== 'semua')<input type="hidden" name="status" value="{{ $filter }}">@endif
        </form>
        <a class="btn" href="{{ route('pengajuan.create', ['mode' => 'dari_pdf']) }}">Proses form PDF masuk</a>
        <a class="btn primary" href="{{ route('pengajuan.create') }}">+ Buat pengajuan</a>
    </div>
</div>
<section class="card flush">
    <div class="card-bar">
        @include('pengajuan._tabs', ['rute' => 'pengajuan.index', 'filter' => $filter, 'extra' => ['q' => $q ?: null]])
        <div class="actions">
            <span class="small muted">{{ $list->total() }} pengajuan</span>
            @if($filter === 'siap' && $list->total())
                <a class="btn primary small" href="{{ route('surat.create') }}">Lanjut ke surat →</a>
            @endif
        </div>
    </div>
    @include('pengajuan._table', ['list' => $list])
    @if($list->hasPages())<div class="pager">{{ $list->links('pagination::simple-default') }}</div>@endif
</section>
@endsection
