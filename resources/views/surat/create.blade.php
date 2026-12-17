@extends('layouts.app')
@section('title', 'Buat surat pencairan')

@use('App\Support\Rupiah')

@section('content')
<div class="page-head">
    <div style="max-width: 720px">
        <h1>Buat Surat Permohonan Pencairan Dana</h1>
        <p class="muted">
            @if($sumber === 'website')
                Centang pengajuan yang akan dicairkan. Form PDF-nya diunggah otomatis ke folder Drive publik dan ditautkan di lampiran.
            @elseif($sumber === 'komputer')
                Unggah form-form pengajuan yang akan dicairkan. Nomornya dibaca dari form, datanya diambil dari sheet Nomor Pengajuan.
            @else
                Pilih dari mana form pengajuan diambil.
            @endif
        </p>
    </div>
    <div class="actions">
        @if($sumber)<a class="btn" href="{{ route('surat.create') }}">Ganti cara</a>@endif
        <a class="btn" href="{{ route('surat.index') }}">Batal</a>
    </div>
</div>

@if($sumber === null)
<div class="pilih-sumber">
    <a class="card opsi-sumber" href="{{ route('surat.create', ['sumber' => 'website']) }}">
        <span class="opsi-ikon"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 13h8M8 16h5"/></svg></span>
        <strong>Ambil file pengajuan dari website</strong>
        <span class="muted">Pilih dari daftar sheet Nomor Pengajuan. Form yang diproses di aplikasi ikut otomatis; form lain bisa diunggah tambahan.</span>
        <span class="opsi-lanjut">Pilih →</span>
    </a>
    <a class="card opsi-sumber" href="{{ route('surat.create', ['sumber' => 'komputer']) }}">
        <span class="opsi-ikon"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V3M7 8l5-5 5 5"/><path d="M5 15v4a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4"/></svg></span>
        <strong>Upload dari komputer</strong>
        <span class="muted">Unggah semua form pengajuan (PDF) yang akan dicairkan. Tidak perlu memilih dari daftar.</span>
        <span class="opsi-lanjut">Pilih →</span>
    </a>
</div>
@else
<form method="post" action="{{ route('surat.store') }}" enctype="multipart/form-data" id="form-surat">
    @csrf
    <input type="hidden" name="sumber" value="{{ $sumber }}">
    <div class="form-main">
        <section class="card">
            <h3>Tanggal surat</h3>
            <div class="grid-3">
                <label class="field"><span>Tanggal (Masehi)</span>
                    <input type="date" name="tanggal" value="{{ old('tanggal', $tanggal->format('Y-m-d')) }}" required></label>
                <label class="field"><span>Tanggal Hijriah <small class="muted">(kosongkan = otomatis)</small></span>
                    <input name="tanggal_hijriah" value="{{ old('tanggal_hijriah') }}" placeholder="{{ $hijriah['teks'] }}"></label>
                @if($sumber === 'website')
                <div class="field"><span>Dipilih</span>
                    <div class="total-pilih"><strong id="jumlah-pilih">0</strong> pengajuan · <strong id="total-pilih">Rp0</strong></div></div>
                @endif
            </div>
            <p class="hint">Hijriah otomatis untuk hari ini: <strong>{{ $hijriah['teks'] }}</strong>
                @if($hijriah['online']) (dari {{ $hijriah['sumber'] }}). @else (perhitungan lokal, karena internet tidak tersedia). @endif
                Bila tanggal surat bukan hari ini, Hijriah-nya diambil otomatis saat surat dibuat. Isi manual bila berbeda dengan ketetapan Kemenag.</p>
        </section>

        @if($sumber === 'website')
        <section class="card">
            <div class="card-head">
                <h3>Pengajuan di sheet Nomor Pengajuan</h3>
                <input type="search" id="cari-baris" placeholder="Saring perihal / nomor" class="search-inline">
            </div>
            <div class="table-wrap">
            <table class="table pilih-table">
                <thead><tr>
                    <th style="width:2rem"></th><th>Nomor</th><th>Tanggal</th><th>Perihal</th><th>Pemohon (lampiran)</th>
                    <th>Rekening</th><th class="num">Nominal</th><th>Sumber</th><th>Status</th>
                </tr></thead>
                <tbody>
                @forelse($baris as $b)
                    @php $kunci = md5($b['nomor']); $dipilih = in_array($b['nomor'], old('pilih', $b['pilih'] ? [$b['nomor']] : []), true); @endphp
                    <tr data-nominal="{{ $b['nominal'] }}" data-cari="{{ strtolower($b['nomor'].' '.$b['perihal'].' '.$b['pengaju']) }}" @class(['redup' => $b['dikecualikan'] || $b['surat']])>
                        <td><input type="checkbox" name="pilih[]" value="{{ $b['nomor'] }}" @checked($dipilih) @disabled($b['dikecualikan'])></td>
                        <td class="mono">{{ $b['nomor'] }}</td>
                        <td>{{ $b['tanggal'] }}</td>
                        <td>{{ $b['perihal'] }}</td>
                        <td><input class="input-kecil" name="pemohon[{{ $kunci }}]" value="{{ old('pemohon.'.$kunci, $b['pemohon']) }}"></td>
                        <td>{{ $b['rekening'] }}</td>
                        <td class="num">{{ Rupiah::format($b['nominal']) }}</td>
                        <td>{{ $b['sumber'] }}</td>
                        <td>
                            @if($b['dikecualikan'])<span class="badge">Tidak lewat surat</span>@endif
                            @if($b['surat'])<span class="badge warn">Surat {{ \App\Support\TanggalIndonesia::panjang($b['surat']->tanggal) }}</span>@endif
                            @if($b['pengajuan'])<span class="badge ok">Form di aplikasi</span>@endif
                            @if($b['lpj'])<span class="badge">LPJ {{ $b['lpj'] }}</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty">Tidak ada data.</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
            <p class="hint">Tercentang otomatis: pengajuan yang diproses di aplikasi dan belum pernah masuk surat. Uang Pangkal tidak lewat surat ini.</p>
        </section>

        <section class="card">
            <h3>Form PDF yang belum ada di aplikasi</h3>
            <label class="field"><span>Unggah form pengajuan (boleh banyak sekaligus)</span>
                <input type="file" name="forms[]" accept="application/pdf" multiple></label>
            <p class="hint">Untuk pengajuan yang diproses di luar aplikasi. File dicocokkan dari tulisan "Nomor : FPA/SLO/…" di form
                (atau nomor di nama file). Bila tidak diunggah, aplikasi mencari file "Form Pengajuan Solo - &lt;perihal&gt;.pdf" yang sudah ada di folder Drive publik.</p>
        </section>

        @else
        <section class="card">
            <h3>Form pengajuan dari komputer</h3>
            <label class="dropzone" id="dropzone">
                <input type="file" name="forms[]" accept="application/pdf" multiple required id="berkas">
                <strong>Pilih atau seret form pengajuan (PDF) ke sini</strong>
                <span class="muted" id="nama-file">Boleh banyak, sekaligus atau ditambah bertahap. Satu file = satu pengajuan.</span>
            </label>
            <p class="hint">Tiap file dicocokkan dari tulisan "Nomor : FPA/SLO/…" di form (atau nomor di nama file, mis. "… 0673.pdf").
                Perihal, rekening, dan nominal untuk lampiran surat diambil dari sheet Nomor Pengajuan; file yang tidak cocok dilaporkan setelah surat dibuat.</p>
        </section>
        @endif

        <div class="form-actions">
            <button class="btn primary">Buat surat</button>
            <span class="muted">Sheet Nomor Pengajuan dan RKA tidak diubah.</span>
        </div>
    </div>
</form>
@endif
@endsection

@push('scripts')
<script>
(function () {
    var input = document.getElementById('berkas'), zone = document.getElementById('dropzone');
    if (input && zone) {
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
    }
    if (!document.querySelector('.pilih-table')) return;
    const rows = Array.from(document.querySelectorAll('.pilih-table tbody tr[data-nominal]'));
    const rp = (n) => 'Rp' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    function hitung() {
        let n = 0, t = 0;
        rows.forEach((r) => { const c = r.querySelector('input[type=checkbox]'); if (c.checked) { n++; t += +r.dataset.nominal; } r.classList.toggle('dipilih', c.checked); });
        document.getElementById('jumlah-pilih').textContent = n;
        document.getElementById('total-pilih').textContent = rp(t);
    }
    rows.forEach((r) => r.querySelector('input[type=checkbox]').addEventListener('change', hitung));
    document.getElementById('cari-baris').addEventListener('input', (e) => {
        const q = e.target.value.trim().toLowerCase();
        rows.forEach((r) => { r.hidden = q !== '' && !r.dataset.cari.includes(q); });
    });
    hitung();
})();
</script>
@endpush
