@extends('layouts.app')
@section('title', 'Unduh Ulang Surat')

@section('content')
<div class="page-head">
    <div>
        <h1>Unduh Ulang Surat</h1>
        <p class="muted">Semua Surat Permohonan Pencairan Dana (KU.02) yang pernah dibuat.</p>
    </div>
    <div class="actions">
        <a class="btn primary" href="{{ route('surat.create') }}">+ Buat surat</a>
    </div>
</div>

<div class="card">
    @if($list->isEmpty())
        <p class="empty">Belum ada surat.</p>
    @else
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>Tanggal</th><th>Hijriah</th><th class="num">Jumlah pengajuan</th><th class="num">SPP</th><th class="num">Daftar Ulang</th><th class="num">Titipan</th><th class="num">Total</th><th><span class="sr-only">Unduh</span></th></tr></thead>
        <tbody>
        @foreach($list as $s)
            <tr class="clickable" onclick="location.href='{{ route('surat.show', $s) }}'">
                <td>{{ \App\Support\TanggalIndonesia::panjang($s->tanggal) }}</td>
                <td>{{ $s->tanggal_hijriah }}</td>
                <td class="num">{{ count($s->items) }}</td>
                <td class="num">{{ \App\Support\Rupiah::format($s->total_spp) }}</td>
                <td class="num">{{ \App\Support\Rupiah::format($s->total_daftar_ulang) }}</td>
                <td class="num">{{ \App\Support\Rupiah::format($s->total_titipan) }}</td>
                <td class="num"><strong>{{ \App\Support\Rupiah::format($s->total) }}</strong></td>
                <td onclick="event.stopPropagation()"><a class="btn-unduh" href="{{ route('surat.pdf', [$s, 'unduh' => 1]) }}" title="Unduh PDF" aria-label="Unduh PDF">
                    <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg></a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div class="pager">{{ $list->links('pagination::simple-default') }}</div>
    @endif
</div>
@endsection
