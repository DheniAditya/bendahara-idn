@extends('layouts.app')
@section('title', 'Uang Saku')

@section('content')
<div class="page-head">
    <div>
        <h1>Form Pengajuan Tarik Uang Saku</h1>
        <p class="muted">Unggah kuitansi pengambilan simpanan wajib siswa. Nama, jumlah, dan tanggal dibaca otomatis.</p>
    </div>
</div>

<form method="post" action="{{ route('uang-saku.store') }}" enctype="multipart/form-data" class="card upload-card">
    @csrf
    <label class="dropzone" id="dropzone">
        <input type="file" name="kuitansi[]" accept="application/pdf" multiple required id="kuitansi">
        <strong>Pilih atau seret PDF kuitansi ke sini</strong>
        <span class="muted" id="nama-file">Boleh banyak file (sekaligus atau ditambah bertahap), atau satu PDF berisi banyak kuitansi</span>
    </label>
    <div class="upload-lampiran">
        @include('pengajuan._lampiran', ['judul' => 'Lampiran tambahan', 'catatan' => 'Digabung setelah kuitansi (mis. rekap atau surat pengantar).'])
    </div>
    <button class="btn primary">Baca kuitansi</button>
    <p class="hint">Form yang dibuat: Tarik Uang Saku &lt;tanggal kuitansi&gt;, sumber <strong>Titipan</strong>, <strong>Non RKA</strong>,
        ditransfer ke {{ config('bendahara.uang_saku.bank') }} a/n {{ config('bendahara.uang_saku.rekening_nama') }} {{ config('bendahara.uang_saku.rekening_nomor') }}.
        Tiap siswa satu baris "MSS a.n &lt;dua kata awal nama&gt;"; kuitansi digabung sebagai lampiran.
        Nomor pengajuan dibuat saat Anda menekan <strong>Proses</strong> di halaman berikutnya.</p>
</form>

@if($terakhir->isNotEmpty())
<div class="card">
    <h3>Pengajuan uang saku terakhir</h3>
    @include('pengajuan._table', ['list' => $terakhir])
</div>
@endif
@endsection

@push('scripts')
<script>
    (function () {
        const input = document.getElementById('kuitansi');
        const zone = document.getElementById('dropzone');
        input.addEventListener('change', () => {
            const n = input.files.length;
            document.getElementById('nama-file').textContent = n ? n + ' file dipilih: ' + Array.from(input.files).map((f) => f.name).join(', ') : '';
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
