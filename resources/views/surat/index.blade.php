@extends('layouts.app')
@section('title', 'Surat Pencairan')

@section('content')
<div class="page-head">
    <div>
        <h1>Surat Permohonan Pencairan Dana</h1>
        <p class="muted">Surat KU.02 ke Bendahara Yayasan beserta lampiran rincian dan link form di Drive.</p>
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
        <thead><tr><th>Tanggal</th><th>Hijriah</th><th class="num">Jumlah pengajuan</th><th class="num">SPP</th><th class="num">Daftar Ulang</th><th class="num">Titipan</th><th class="num">Total</th></tr></thead>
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
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div class="pager">{{ $list->links('pagination::simple-default') }}</div>
    @endif
</div>
@endsection
