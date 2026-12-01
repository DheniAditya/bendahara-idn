@extends('layouts.app')
@section('title', 'Rekening Tujuan')

@section('content')
<div class="page-head">
    <div>
        <p class="muted mono">PENGATURAN</p>
        <h1>Rekening Tujuan</h1>
        <p class="muted">Rekening yang sering dipakai. Saat membuat pengajuan, cukup pilih dari daftar ini untuk mengisi bank, nomor, dan atas nama.</p>
    </div>
    <form method="get" class="search-box" role="search">
        <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <label class="sr-only" for="cari-rekening">Cari rekening</label>
        <input id="cari-rekening" type="search" name="q" value="{{ $q }}" placeholder="Cari nama, nomor, bank…">
    </form>
</div>

<section class="card">
    <div class="card-head">
        <h3>{{ $ubah ? 'Ubah rekening' : 'Tambah rekening' }}</h3>
        @if($ubah)<a class="small" href="{{ route('pengaturan.rekening') }}">Batal ubah</a>@endif
    </div>
    <form method="post" action="{{ $ubah ? route('pengaturan.rekening.update', $ubah) : route('pengaturan.rekening.store') }}" class="rek-form">
        @csrf
        @if($ubah) @method('PUT') @endif
        <label class="field"><span>Bank</span>
            <input name="bank" value="{{ old('bank', $ubah?->bank) }}" required placeholder="BSI" list="list-bank"></label>
        <label class="field"><span>Nomor rekening</span>
            <input name="nomor" value="{{ old('nomor', $ubah?->nomor) }}" required placeholder="7202954884" inputmode="numeric"></label>
        <label class="field"><span>Atas nama</span>
            <input name="nama" value="{{ old('nama', $ubah?->nama) }}" required placeholder="Nama pemilik rekening"></label>
        <label class="field"><span>Keterangan <small class="muted">(opsional)</small></span>
            <input name="keterangan" value="{{ old('keterangan', $ubah?->keterangan) }}" placeholder="Katering, Pembina ekskul…"></label>
        <button class="btn primary">{{ $ubah ? 'Simpan' : '+ Tambah' }}</button>
    </form>
    <datalist id="list-bank">
        @foreach(['BSI', 'BCA', 'BRI', 'BNI', 'Mandiri', 'BPD Jateng', 'Muamalat', 'CIMB Niaga', 'BTN'] as $b)<option value="{{ $b }}">@endforeach
    </datalist>
</section>

<section class="card flush">
    <div class="card-bar">
        <h3 style="margin: 0; font-size: 15px">Daftar rekening</h3>
        <span class="small muted">{{ $list->count() }} rekening</span>
    </div>
    @if($list->isEmpty())
        <p class="muted empty">{{ $q !== '' ? 'Tidak ada rekening yang cocok.' : 'Belum ada rekening tersimpan.' }}</p>
    @else
    <div class="table-wrap">
    <table class="table meja-table rek">
        <thead><tr><th>Bank</th><th>Nomor rekening</th><th>Atas nama</th><th>Keterangan</th><th><span class="sr-only">Aksi</span></th></tr></thead>
        <tbody>
        @foreach($list as $r)
            <tr @class(['disunting' => $ubah?->id === $r->id])>
                <td><strong>{{ $r->bank }}</strong></td>
                <td class="mono">{{ $r->nomor }}</td>
                <td>{{ $r->nama }}</td>
                <td class="muted">{{ $r->keterangan ?: '—' }}</td>
                <td class="aksi">
                    <div class="actions" style="flex-wrap: nowrap">
                        <a class="btn small" href="{{ route('pengaturan.rekening', ['ubah' => $r->id]) }}">Ubah</a>
                        <form method="post" action="{{ route('pengaturan.rekening.destroy', $r) }}" onsubmit="return confirm('Hapus rekening {{ addslashes($r->bank.' '.$r->nomor.' a.n '.$r->nama) }} dari daftar?')">
                            @csrf @method('DELETE')
                            <button class="hapus" title="Hapus rekening" aria-label="Hapus rekening {{ $r->nama }}">
                                <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/></svg>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</section>
@endsection
