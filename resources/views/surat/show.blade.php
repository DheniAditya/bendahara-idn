@extends('layouts.app')
@section('title', $s->judul())

@use('App\Support\Rupiah')
@use('App\Support\Terbilang')
@use('App\Support\TanggalIndonesia')

@section('content')
<div class="page-head">
    <div>
        <p class="muted mono">KU.02 · {{ count($s->items) }} pengajuan</p>
        <h1>{{ $s->judul() }}</h1>
        <p class="muted">{{ TanggalIndonesia::panjang($s->tanggal) }} / {{ $s->tanggal_hijriah }}</p>
    </div>
</div>

<section class="card hasil-card">
    <span class="hasil-ikon"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg></span>
    <div class="hasil-teks">
        <strong>Selesai. Surat siap diunduh.</strong>
        <span>{{ $s->judul() }} · {{ Rupiah::format($s->total) }}</span>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('surat.pdf', $s) }}" target="_blank">Lihat</a>
        <a class="btn primary" href="{{ route('surat.pdf', [$s, 'unduh' => 1]) }}">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
            Unduh PDF
        </a>
    </div>
</section>

@if($s->catatan)
    <div class="flash warn"><strong>Catatan:</strong><br>{!! nl2br(e($s->catatan)) !!}</div>
@endif

<details class="card detail-lipat">
    <summary>Detail &amp; ubah surat</summary>
<div class="grid-2 top">
    <section class="card">
        <h3>Ringkasan dana</h3>
        <table class="kv">
            <tr><th>1. Pengajuan Dana SPP</th><td>{{ Rupiah::format($s->total_spp) }}</td></tr>
            <tr><th>2. Pengajuan Dana Daftar Ulang</th><td>{{ Rupiah::format($s->total_daftar_ulang) }}</td></tr>
            <tr><th>3. Pengajuan Dana Titipan</th><td>{{ Rupiah::format($s->total_titipan) }}</td></tr>
            <tr><th>TOTAL PENGAJUAN</th><td><strong>{{ Rupiah::format($s->total) }}</strong></td></tr>
        </table>
        <p class="terbilang">( {{ Terbilang::rupiah($s->total) }} )</p>
    </section>

    <form class="card" method="post" action="{{ route('surat.update', $s) }}" id="form-ubah">
        @csrf @method('PUT')
        <h3>Ubah & buat ulang PDF</h3>
        <label class="field"><span>Tanggal Hijriah</span>
            <input name="tanggal_hijriah" value="{{ $s->tanggal_hijriah }}" required></label>
        <p class="hint">Nama pemohon bisa diubah langsung di tabel lampiran di bawah.</p>
        <button class="btn primary">Simpan & buat ulang PDF</button>
    </form>
</div>

<section class="card">
    <h3>Lampiran: daftar rincian eksekusi pembayaran</h3>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>No</th><th>No. Pengajuan</th><th>Deskripsi Keperluan</th><th>Pemohon</th><th>Nama & Bank Penerima</th><th class="num">Nominal</th><th>Sumber</th><th>Link</th></tr></thead>
        <tbody>
        @foreach($s->items as $i => $it)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td class="mono">{{ $it['nomor'] }}</td>
                <td>{{ $it['perihal'] }}</td>
                <td><input class="input-kecil" form="form-ubah" name="pemohon[{{ $i }}]" value="{{ $it['pemohon'] }}"></td>
                <td>{{ $it['penerima'] }}</td>
                <td class="num">{{ Rupiah::format($it['nominal']) }}</td>
                <td>{{ $it['sumber'] }}</td>
                <td>
                    @if($it['link'])<a href="{{ $it['link'] }}" target="_blank" rel="noopener">Form ↗</a>
                    @else<span class="badge err">Tidak ada</span>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr><th colspan="5" class="num">TOTAL</th><th class="num">{{ Rupiah::format($s->total) }}</th><th colspan="2"></th></tr></tfoot>
    </table>
    </div>
</section>

</details>

<form method="post" action="{{ route('surat.destroy', $s) }}" class="danger-zone"
      onsubmit="return confirm('Hapus surat ini dari aplikasi? File form di Drive tidak dihapus.')">
    @csrf @method('DELETE')
    <button class="link danger">Hapus dari aplikasi</button>
</form>
@endsection
