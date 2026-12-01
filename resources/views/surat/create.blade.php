@extends('layouts.app')
@section('title', 'Buat surat pencairan')

@use('App\Support\Rupiah')

@section('content')
<div class="page-head">
    <div>
        <h1>Buat Surat Permohonan Pencairan Dana</h1>
        <p class="muted">Centang pengajuan yang akan dicairkan. Form PDF-nya diunggah otomatis ke folder Drive publik dan ditautkan di lampiran.</p>
    </div>
    <a class="btn" href="{{ route('surat.index') }}">Batal</a>
</div>

@if($error)
    <div class="flash err">Tidak bisa membaca sheet Nomor Pengajuan: {{ $error }}</div>
@endif

<form method="post" action="{{ route('surat.store') }}" enctype="multipart/form-data" id="form-surat">
    @csrf
    <div class="form-main">
        <section class="card">
            <h3>Tanggal surat</h3>
            <div class="grid-3">
                <label class="field"><span>Tanggal (Masehi)</span>
                    <input type="date" name="tanggal" value="{{ old('tanggal', $tanggal->format('Y-m-d')) }}" required></label>
                <label class="field"><span>Tanggal Hijriah <small class="muted">(kosongkan = otomatis)</small></span>
                    <input name="tanggal_hijriah" value="{{ old('tanggal_hijriah') }}" placeholder="{{ $hijriah }}"></label>
                <div class="field"><span>Dipilih</span>
                    <div class="total-pilih"><strong id="jumlah-pilih">0</strong> pengajuan · <strong id="total-pilih">Rp0</strong></div></div>
            </div>
            <p class="hint">Hijriah otomatis untuk hari ini: <strong>{{ $hijriah }}</strong>. Isi manual bila berbeda dengan ketetapan Kemenag.</p>
        </section>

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

        <div class="form-actions">
            <button class="btn primary">Buat surat</button>
            <span class="muted">Sheet Nomor Pengajuan dan RKA tidak diubah.</span>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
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
