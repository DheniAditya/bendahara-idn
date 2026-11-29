@extends('layouts.app')
@section('title', 'Proses form PDF masuk')

@section('hero')
    <p class="kicker">Form PDF masuk</p>
    <h1 class="hero-title">Proses form PDF masuk</h1>
    <p class="lead">Unggah form pengajuan dari pengaju. Data dibaca otomatis; Anda cukup memilih kode RKA.</p>
@endsection

@section('content')

<form method="post" action="{{ route('pengajuan.store') }}" enctype="multipart/form-data" class="card upload-card">
    @csrf
    <input type="hidden" name="mode" value="dari_pdf">
    <label class="dropzone" id="dropzone">
        <input type="file" name="sumber_pdf" accept="application/pdf" required id="sumber_pdf">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M12 18v-6m0 0-3 3m3-3 3 3"/></svg>
        <strong>Pilih atau seret file PDF ke sini</strong>
        <span class="muted" id="nama-file">Form Pengajuan Dana (ekspor dari Excel / Google Sheets)</span>
    </label>
    <button class="btn primary">Baca form<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m0 0-6-6m6 6-6 6"/></svg></button>
    <p class="hint">Yang diisi aplikasi di atas form asli: nomor pengajuan, Kesesuaian Anggaran RKA, centang status,
        terbilang (bila kosong / error), dan tanda tangan yang belum ada. Halaman lain di file (mis. nota) ikut tersimpan.</p>
</form>
@endsection

@push('scripts')
<script>
    (function () {
        const input = document.getElementById('sumber_pdf');
        const zone = document.getElementById('dropzone');
        input.addEventListener('change', () => {
            document.getElementById('nama-file').textContent = input.files[0] ? input.files[0].name : '';
        });
        ['dragover', 'dragenter'].forEach((e) => zone.addEventListener(e, (ev) => { ev.preventDefault(); zone.classList.add('over'); }));
        ['dragleave', 'drop'].forEach((e) => zone.addEventListener(e, () => zone.classList.remove('over')));
        zone.addEventListener('drop', (ev) => {
            ev.preventDefault();
            if (ev.dataTransfer.files.length) {
                input.files = ev.dataTransfer.files;
                input.dispatchEvent(new Event('change'));
            }
        });
    })();
</script>
@endpush
