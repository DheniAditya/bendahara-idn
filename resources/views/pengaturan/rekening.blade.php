@extends('layouts.app')
@section('title', 'Rekening Tujuan')

@section('content')
<div class="page-head">
    <div style="max-width: 640px">
        <p class="muted mono">PENGATURAN</p>
        <h1>Rekening Tujuan</h1>
        <p class="muted">Rekening yang sering dipakai. Saat mengisi pengajuan, pilih dari daftar ini untuk mengisi bank, nomor, dan atas nama sekaligus.</p>
    </div>
    @unless($belumMigrasi)
    <div class="actions">
        <form method="get" class="search-box" role="search">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <label class="sr-only" for="cari-rekening">Cari rekening</label>
            <input id="cari-rekening" type="search" name="q" value="{{ $q }}" placeholder="Cari nama, nomor, bank…">
        </form>
        <form method="post" action="{{ route('pengaturan.rekening.impor') }}" onsubmit="return confirm('Tambahkan semua rekening dari sheet Nomor Pengajuan yang belum ada di daftar?\n\nRekening yang sudah tersimpan tidak diubah.')">
            @csrf
            <button class="btn" title="Tambahkan rekening dari sheet Nomor Pengajuan yang belum ada di daftar">Impor dari sheet</button>
        </form>
        <a class="btn primary" href="{{ route('pengaturan.rekening', ['tambah' => 1]) }}">+ Tambah rekening baru</a>
    </div>
    @endunless
</div>

@if($belumMigrasi)
    <div class="flash warn">
        <strong>Tabel rekening belum dibuat.</strong> Jalankan perintah berikut di folder aplikasi, lalu muat ulang halaman ini:
        <pre class="perintah">php artisan migrate</pre>
    </div>
@else

@if($tambah || $ubah)
<section class="card rek-editor">
    <div class="card-head">
        <h3>{{ $ubah ? 'Edit rekening' : 'Tambah rekening baru' }}</h3>
        <a class="btn small" href="{{ route('pengaturan.rekening') }}">Tutup</a>
    </div>
    <form method="post" action="{{ $ubah ? route('pengaturan.rekening.update', $ubah) : route('pengaturan.rekening.store') }}" class="rek-form">
        @csrf
        @if($ubah) @method('PUT') @endif
        <label class="field"><span>Bank</span>
            <input name="bank" value="{{ old('bank', $ubah?->bank) }}" required placeholder="BSI" list="list-bank" autofocus></label>
        <label class="field"><span>Nomor rekening</span>
            <input name="nomor" value="{{ old('nomor', $ubah?->nomor) }}" required placeholder="7202954884" inputmode="numeric"></label>
        <label class="field"><span>Atas nama</span>
            <input name="nama" value="{{ old('nama', $ubah?->nama) }}" required placeholder="Nama pemilik rekening"></label>
        <label class="field"><span>Keterangan <small class="muted">(opsional)</small></span>
            <input name="keterangan" value="{{ old('keterangan', $ubah?->keterangan) }}" placeholder="Katering, pembina ekskul…"></label>
        <button class="btn primary">{{ $ubah ? 'Simpan perubahan' : 'Simpan rekening' }}</button>
    </form>
    <datalist id="list-bank">
        @foreach(['BSI', 'BCA', 'BRI', 'BNI', 'Mandiri', 'BPD Jateng', 'Muamalat', 'CIMB Niaga', 'BTN'] as $b)<option value="{{ $b }}">@endforeach
    </datalist>
</section>
@endif

<section class="card flush">
    <div class="card-bar">
        <h3 style="margin: 0; font-size: 15px">Rekening tersimpan</h3>
        <span class="small muted">{{ $list->count() }} rekening{{ $q !== '' ? ' · hasil cari "'.$q.'"' : '' }}</span>
    </div>
    @if($list->isEmpty())
        <div class="empty">
            <p class="muted" style="margin: 0 0 12px">{{ $q !== '' ? 'Tidak ada rekening yang cocok.' : 'Belum ada rekening tersimpan.' }}</p>
            @if($q === '')<a class="btn primary small" href="{{ route('pengaturan.rekening', ['tambah' => 1]) }}">+ Tambah rekening baru</a>@endif
        </div>
    @else
    <div class="table-wrap">
    <table class="table meja-table rek">
        <thead><tr><th>Bank</th><th>Nomor rekening</th><th>Atas nama</th><th>Keterangan</th><th class="num">Riwayat</th><th><span class="sr-only">Aksi</span></th></tr></thead>
        <tbody>
        @foreach($list as $r)
            <tr @class(['disunting' => $ubah?->id === $r->id || $riwayat?->id === $r->id])>
                <td><strong>{{ $r->bank }}</strong></td>
                <td class="mono">{{ $r->nomor }}</td>
                <td>{{ $r->nama }}</td>
                <td class="muted">{{ $r->keterangan ?: '—' }}</td>
                <td class="num riwayat-sel">
                    @php($st = $statistik[$r->id] ?? ['jumlah' => 0, 'total' => 0])
                    @if($st['jumlah'])
                        <a href="{{ route('pengaturan.rekening', ['riwayat' => $r->id]) }}#riwayat">{{ $st['jumlah'] }} pengajuan</a>
                        <small>{{ \App\Support\Rupiah::format($st['total']) }}</small>
                    @else
                        <span class="muted">—</span>
                    @endif
                </td>
                <td class="aksi">
                    <div class="aksi-baris">
                        <a class="btn small" href="{{ route('pengaturan.rekening', ['ubah' => $r->id]) }}">
                            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>Edit
                        </a>
                        <form method="post" action="{{ route('pengaturan.rekening.destroy', $r) }}" onsubmit="return confirm('Hapus rekening {{ addslashes($r->bank.' '.$r->nomor.' a.n '.$r->nama) }} dari daftar?')">
                            @csrf @method('DELETE')
                            <button class="btn small danger-soft" aria-label="Hapus rekening {{ $r->nama }}">
                                <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>Hapus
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
@if($riwayat)
<section class="card flush" id="riwayat">
    <div class="card-bar">
        <div>
            <h3 style="margin: 0; font-size: 15px">Riwayat: {{ $riwayat->bank }} · {{ $riwayat->nama }}</h3>
            <span class="small muted">{{ $riwayat->nomor }} · {{ $riwayatList->count() }} pengajuan · total {{ \App\Support\Rupiah::format((int) $riwayatList->sum('total')) }}</span>
        </div>
        <a class="btn small" href="{{ route('pengaturan.rekening') }}">Tutup riwayat</a>
    </div>
    @include('pengajuan._table', ['list' => $riwayatList, 'hapus' => false])
</section>
@endif
@endif
@endsection
