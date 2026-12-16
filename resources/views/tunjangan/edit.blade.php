@extends('layouts.app')
@section('title', 'Ubah pengajuan tunjangan')

@php
    $t = $p->meta['tunjangan'] ?? [];
    $jenis = old('jenis', $t['jenis'] ?? 'Kesehatan Rawat Jalan');
    $daftarJenis = array_unique(array_merge(config('bendahara.tunjangan.jenis', []), [$jenis]));
@endphp

@section('content')
<div class="page-head">
    <div style="max-width: 700px">
        <h1>Pengajuan tunjangan</h1>
        <p class="muted">Data dibaca dari form tunjangan. Periksa, pilih kode RKA, lalu simpan. Saat diproses: dicatat di sheet Nomor Pengajuan & RKA,
            lalu tanda tangan Kepala Unit ditempel di kolom "Disetujui oleh".</p>
    </div>
    <div class="actions">
        @if($p->sumber_pdf_path)<a class="btn" href="{{ route('pengajuan.berkas', [$p, 'sumber']) }}" target="_blank">Lihat form asli ↗</a>@endif
        <a class="btn" href="{{ route('pengajuan.show', $p) }}">Batal</a>
    </div>
</div>

@if($p->processed_sheet_at)
    <div class="flash warn">Pengajuan ini sudah diproses ({{ $p->nomor }}). Perubahan di sini tidak mengubah sheet Nomor Pengajuan / RKA.</div>
@endif

<form method="post" action="{{ route('tunjangan.update', $p) }}" class="form-main" enctype="multipart/form-data">
    @csrf @method('PUT')

    <section class="card">
        <h3>Dari form tunjangan</h3>
        <dl class="ringkas-baca">
            <div><dt>Nama di form</dt><dd>{{ $t['nama_form'] ?? '—' }}</dd></div>
            <div><dt>Total pengajuan</dt><dd>{{ \App\Support\Rupiah::format((int) ($t['total_pengajuan'] ?? 0)) }}</dd></div>
            <div><dt>Nominal disetujui</dt><dd>{{ ! empty($t['nominal_disetujui']) ? \App\Support\Rupiah::format((int) $t['nominal_disetujui']) : 'kosong' }}</dd></div>
            <div><dt>Tanggal form</dt><dd>{{ ! empty($t['tanggal_form']) ? \App\Support\TanggalIndonesia::panjang(new DateTimeImmutable($t['tanggal_form'])) : '—' }}</dd></div>
            @if(! empty($t['diagnosa']) || str_starts_with($jenis, 'Kesehatan'))
                <div><dt>Hasil diagnosa</dt><dd>{{ $t['diagnosa'] ?: 'kosong' }}</dd></div>
                <div><dt>Rumah sakit</dt><dd>{{ $t['rumah_sakit'] ?? '—' }}</dd></div>
            @endif
        </dl>
    </section>

    <section class="card">
        <h3>Data pengajuan</h3>
        <div class="grid-3">
            <label class="field"><span>Jenis tunjangan</span>
                <select name="jenis" id="jenis">
                    @foreach($daftarJenis as $j)<option @selected($jenis === $j)>{{ $j }}</option>@endforeach
                </select></label>
            <label class="field"><span>Nama pemohon (tanpa gelar)</span>
                <input name="nama" id="nama" value="{{ old('nama', $p->rekening_nama) }}" required></label>
            <label class="field"><span>Sumber dana</span>
                <select name="sumber_dana">
                    @foreach(config('bendahara.sumber_dana') as $s)<option @selected(old('sumber_dana', $p->sumber_dana) === $s)>{{ $s }}</option>@endforeach
                </select></label>
        </div>
        <label class="field"><span>Perihal <small class="muted">(otomatis dari jenis & nama; boleh diubah, mis. "Tunjangan Kematian Ibu dari …")</small></span>
            <input name="digunakan_untuk" id="perihal" value="{{ old('digunakan_untuk', $p->digunakan_untuk) }}" required maxlength="200"></label>
        <div class="grid-3">
            <label class="field"><span>Bank</span>
                <input name="bank" value="{{ old('bank', $p->bank) }}" required list="list-bank"></label>
            <label class="field"><span>Nomor rekening</span>
                <input name="rekening_nomor" value="{{ old('rekening_nomor', $p->rekening_nomor) }}" required inputmode="numeric"></label>
            <label class="field"><span>Nominal (yang disetujui)</span>
                <input name="nominal" value="{{ old('nominal', $p->total ? number_format($p->total, 0, ',', '.') : '') }}" required inputmode="numeric"></label>
        </div>
        <datalist id="list-bank">@foreach(['BSI', 'BCA', 'BRI', 'BNI', 'Mandiri', 'BPD Jateng', 'Muamalat'] as $b)<option value="{{ $b }}">@endforeach</datalist>
    </section>

    <section class="card" data-saran-baris
             data-cari="{{ \App\Http\Controllers\TunjanganController::cariRka($jenis) }}"
             data-tanggal="{{ now()->format('Y-m-d') }}" data-total="{{ $p->total }}">
        <h3>Kode RKA</h3>
        @if($p->processed_rka_at)
            <p><span class="badge ok">Sudah ditulis ke RKA</span> <span class="mono">{{ $p->rka_kode ?? 'Non RKA' }}</span></p>
        @else
        <div class="rka-baris">
            <select name="rka_mode" data-mode aria-label="Jenis anggaran">
                <option value="rka" @selected($p->rka_mode !== 'non_rka')>Pakai RKA</option>
                <option value="non_rka" @selected($p->rka_mode === 'non_rka')>Non RKA</option>
            </select>
            <label class="sr-only" for="rka_kode">Kode RKA</label>
            <input id="rka_kode" name="rka_kode" value="{{ old('rka_kode', $p->rka_kode) }}" placeholder="RKA/IDN-SLO/2026/XII/…" data-kode>
        </div>
        <div class="saran" data-saran></div>
        <p class="hint">Saran dicari di tab RKA bulan berjalan dari nama kegiatan "{{ \App\Http\Controllers\TunjanganController::cariRka($jenis) }}".
            Bila tab bulan ini belum ada, RKA tidak ditulis dan aplikasi memberi tahu sisa pagunya. Bila semua slot kodenya terisi, kolom slot baru dibuat di kanan.</p>
        @endif
    </section>

    <section class="card">
        <h3>Lampiran tambahan</h3>
        @include('pengajuan._lampiran', ['judul' => 'Gabungkan lampiran di belakang form tunjangan'])
    </section>

    <div class="form-actions">
        <button class="btn primary">Simpan</button>
        <span class="muted">Setelah disimpan, tekan <strong>Proses</strong> di halaman detail untuk menulis ke sheet & RKA dan menempel tanda tangan.</span>
    </div>
</form>
@endsection

@push('scripts')
<meta name="rka-search" content="{{ route('rka.search') }}">
<script src="{{ asset('js/saran-rka.js') }}?v=1"></script>
<script>
(function () {
    // Perihal ikut berubah saat jenis / nama diubah, selama belum diketik manual.
    var jenis = document.getElementById('jenis'), nama = document.getElementById('nama'), perihal = document.getElementById('perihal');
    var otomatis = function () { return 'Tunjangan ' + jenis.value + ' a.n ' + nama.value.trim(); };
    var manual = perihal.value !== otomatis();
    perihal.addEventListener('input', function () { manual = true; });
    [jenis, nama].forEach(function (el) { el.addEventListener('input', function () { if (!manual) perihal.value = otomatis(); }); });
    jenis.addEventListener('change', function () { if (!manual) perihal.value = otomatis(); });
})();
</script>
@endpush
