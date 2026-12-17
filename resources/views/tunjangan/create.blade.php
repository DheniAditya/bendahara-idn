@extends('layouts.app')
@section('title', 'Pengajuan Tunjangan')

@section('content')
<div class="page-head">
    <div style="max-width: 680px">
        <h1>Pengajuan Tunjangan</h1>
        <p class="muted">Unggah Form Tunjangan Yayasan IDN (kesehatan rawat jalan / rawat inap, pernikahan, kelahiran anak, kematian keluarga).
            Datanya dibaca otomatis, lalu dicatat di sheet Nomor Pengajuan & RKA seperti pengajuan biasa.</p>
    </div>
</div>

<form method="post" action="{{ route('tunjangan.store') }}" enctype="multipart/form-data" class="card upload-card">
    @csrf
    <label class="dropzone" id="dropzone">
        <input type="file" name="form[]" accept="application/pdf" required id="berkas" multiple>
        <strong>Pilih atau seret form tunjangan (PDF) ke sini</strong>
        <span class="muted" id="nama-file">Boleh beberapa file, sekaligus atau ditambah bertahap. Halaman lampiran (kuitansi, akta, dll.) ikut tersimpan.</span>
    </label>
    <div class="upload-lampiran">
        @include('pengajuan._lampiran', ['judul' => 'Lampiran tambahan', 'catatan' => 'Digabung di belakang form tunjangan (untuk satu form). Bila mengunggah beberapa form sekaligus, tambahkan lampiran per pengajuan di halaman berikutnya.'])
    </div>
    <button class="btn primary" id="tombol-baca">Baca form</button>
    <div class="hint">
        <strong>Yang dilakukan aplikasi:</strong>
        <ul class="plain-list">
            <li>Perihal dibuat otomatis: <em>Tunjangan &lt;jenis&gt; a.n &lt;nama tanpa gelar&gt;</em>, mis. "Tunjangan Pernikahan a.n Muhammad Farhan Mubarak".</li>
            <li>Nominal = <em>Nominal Yang disetujui</em> (bila kosong: Total Pengajuan). Rekening a.n pemohon; bila bank tidak tertulis dianggap BSI. Sumber dana SPP.</li>
            <li>Saran kode RKA dicari dari jenisnya: Tunjangan Kesehatan Rawat Jalan / Rawat Inap, atau Tunjangan Lainnya.</li>
            <li>Form tidak diubah selain menempel tanda tangan Kepala Unit di kolom "Disetujui oleh" dan mengganti titik-titik di bawahnya dengan
                <strong>{{ config('bendahara.tunjangan.nama_kepala_unit') }}</strong>. File disimpan dengan nama aslinya.</li>
        </ul>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
    var input = document.getElementById('berkas'), zone = document.getElementById('dropzone');
    input.addEventListener('change', function () {
        var n = input.files.length;
        document.getElementById('nama-file').textContent = n > 1 ? n + ' file: ' + Array.from(input.files).map(function (f) { return f.name; }).join(', ') : (n ? input.files[0].name : '');
        document.getElementById('tombol-baca').textContent = n > 1 ? 'Baca ' + n + ' form' : 'Baca form';
    });
    ['dragover', 'dragenter'].forEach(function (e) { zone.addEventListener(e, function (ev) { ev.preventDefault(); zone.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (e) { zone.addEventListener(e, function () { zone.classList.remove('over'); }); });
    zone.addEventListener('drop', function (ev) {
        ev.preventDefault();
        if (ev.dataTransfer.files.length) { input.files = ev.dataTransfer.files; input.dispatchEvent(new Event('change')); }
    });
})();
</script>
@endpush
