@extends('layouts.app')
@section('title', 'Unduh Ulang Pengajuan')

@section('content')
<div class="page-head">
    <div>
        <h1>Unduh Ulang Pengajuan</h1>
        <p class="muted">Semua form yang pernah dibuat di aplikasi, terbaru di atas.</p>
    </div>
    <form method="get" class="search-box" role="search">
        <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <label class="sr-only" for="cari-pengajuan">Cari pengajuan</label>
        <input id="cari-pengajuan" type="search" name="q" value="{{ $q }}" placeholder="Cari nomor FPA, perihal, penerima…">
    </form>
</div>
<section class="card flush">
    @include('pengajuan._table', ['list' => $list])
    @if($list->hasPages())<div class="pager">{{ $list->links('pagination::simple-default') }}</div>@endif
</section>
@endsection
