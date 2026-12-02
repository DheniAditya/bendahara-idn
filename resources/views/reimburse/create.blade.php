@extends('layouts.app')
@section('title', 'Pengajuan Reimburse')

@section('content')
<div class="page-head">
    <div style="max-width: 680px">
        <h1>Pengajuan Reimburse</h1>
        <p class="muted">Dari kuitansi, nota (mis. Shopee), atau LPJ. Aplikasi membuat Form Pengajuan Dana dari nol, menggabungkan lampirannya di belakang form,
            dan membaca total nota PDF otomatis bila bisa.</p>
    </div>
</div>

<form method="post" action="{{ route('reimburse.store') }}" enctype="multipart/form-data" class="form-main">
    @csrf
    <section class="card">
        <h3>1. Kuitansi / nota / LPJ</h3>
        <label class="dropzone" id="dropzone">
            <input type="file" name="berkas[]" accept="application/pdf,image/png,image/jpeg" required id="berkas" multiple>
            <strong>Pilih atau seret file ke sini</strong>
            <span class="muted" id="nama-file">PDF, JPG, atau PNG; boleh beberapa. Untuk nota Shopee yang dipakai "Total Pembayaran" (sudah termasuk ongkir & biaya layanan).</span>
        </label>
    </section>

    <section class="card">
        <h3>2. Keperluan</h3>
        <label class="field"><span>Reimburse untuk apa?</span>
            <div class="awalan"><span>Reimburse</span>
                <input name="untuk" value="{{ old('untuk') }}" required maxlength="180" placeholder="Pembelian Vitamin C / Pengurusan Perizinan Sekolah"></div>
        </label>
        <div class="grid-2">
            <label class="field"><span>Sumber dana <small class="muted">(ikut RKA, biasanya SPP)</small></span>
                <select name="sumber_dana">
                    @foreach(config('bendahara.sumber_dana') as $s)<option @selected(old('sumber_dana', 'SPP') === $s)>{{ $s }}</option>@endforeach
                </select></label>
            <label class="cek" style="align-self: end; min-height: 46px">
                <input type="hidden" name="ttd_direktur" value="0">
                <input type="checkbox" name="ttd_direktur" value="1" @checked(old('ttd_direktur'))>
                Tanda tangan sampai Direktur Pendidikan <small class="muted">(otomatis bila di atas {{ \App\Support\Rupiah::format(config('bendahara.batas_ttd_direktur')) }})</small>
            </label>
        </div>
    </section>

    <section class="card">
        <h3>3. Rekening tujuan</h3>
        <div class="rek-pilih" style="margin: 0 0 14px">
            @if($rekeningTujuan->isNotEmpty())
            <label class="sr-only" for="rek-pilih">Pilih dari daftar rekening</label>
            <select id="rek-pilih" data-rek-pilih>
                <option value="">Pilih dari daftar rekening tersimpan…</option>
                @foreach($rekeningTujuan as $r)
                    <option value="{{ $r->id }}" data-rek='@json($r->untukForm())'>{{ $r->label() }} — {{ $r->nomor }}</option>
                @endforeach
            </select>
            @endif
            <a class="small" href="{{ route('pengaturan.rekening') }}" target="_blank">Kelola daftar rekening ↗</a>
        </div>
        <div class="grid-3">
            <label class="field"><span>Bank</span>
                <input name="bank" value="{{ old('bank') }}" required placeholder="BSI"></label>
            <label class="field"><span>Nomor rekening</span>
                <input name="rekening_nomor" value="{{ old('rekening_nomor') }}" required></label>
            <label class="field"><span>Atas nama</span>
                <input name="rekening_nama" value="{{ old('rekening_nama') }}" required></label>
        </div>
    </section>

    <div class="form-actions">
        <button class="btn primary" id="tombol-buat">Buat draft reimburse</button>
        <span class="muted">Berikutnya: rapikan rincian (satu baris per item atau dikelompokkan per jenis), pilih kode RKA, simpan, lalu proses.</span>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
    var input = document.getElementById('berkas'), zone = document.getElementById('dropzone');
    input.addEventListener('change', function () {
        var n = input.files.length;
        document.getElementById('nama-file').textContent = n ? n + ' file: ' + Array.from(input.files).map(function (f) { return f.name; }).join(', ') : '';
    });
    ['dragover', 'dragenter'].forEach(function (e) { zone.addEventListener(e, function (ev) { ev.preventDefault(); zone.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (e) { zone.addEventListener(e, function () { zone.classList.remove('over'); }); });
    zone.addEventListener('drop', function (ev) {
        ev.preventDefault();
        if (ev.dataTransfer.files.length) { input.files = ev.dataTransfer.files; input.dispatchEvent(new Event('change')); }
    });
    var pilih = document.querySelector('[data-rek-pilih]');
    if (pilih) pilih.addEventListener('change', function () {
        var o = pilih.selectedOptions[0];
        if (!o || !o.dataset.rek) return;
        var d = JSON.parse(o.dataset.rek);
        Object.keys(d).forEach(function (k) { var el = document.querySelector('[name="' + k + '"]'); if (el) el.value = d[k]; });
    });
})();
</script>
@endpush
