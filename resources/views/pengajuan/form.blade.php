@extends('layouts.app')
@section('title', $p->exists ? 'Ubah pengajuan' : 'Buat pengajuan')

@php
    $mode = old('mode', $p->mode ?? 'baru');
    $items = old('items', $items);
    if (! $items) { $items = [['jenis' => '', 'spesifikasi' => '', 'volume' => 1, 'satuan' => '', 'harga' => '']]; }
    $tgl = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
@endphp

@section('content')
<div class="page-head">
    <div>
        <h1>{{ $p->exists ? 'Ubah pengajuan' : ($mode === 'dari_pdf' ? 'Proses form PDF masuk' : 'Buat pengajuan baru') }}</h1>
        <p class="muted">
            @if($mode === 'dari_pdf')
                Unggah form dari pengaju, lalu salin datanya ke isian di bawah. Form akan dibuat ulang dengan nomor, data RKA, dan tanda tangan.
            @else
                Isi data pengajuan. Nomor FPA dan data RKA diisi otomatis saat diproses.
            @endif
        </p>
    </div>
    @if($p->exists)<a class="btn" href="{{ route('pengajuan.show', $p) }}">Batal</a>@endif
</div>

@if($p->processed_sheet_at)
    <div class="flash warn">Pengajuan ini sudah diproses ({{ $p->nomor }}). Perubahan di sini hanya memengaruhi PDF, tidak mengubah sheet Nomor Pengajuan / RKA.</div>
@endif

<form method="post" enctype="multipart/form-data"
      action="{{ $p->exists ? route('pengajuan.update', $p) : route('pengajuan.store') }}"
      id="form-pengajuan" @class(['with-preview' => $mode === 'dari_pdf'])>
    @csrf
    @if($p->exists) @method('PUT') @endif
    <input type="hidden" name="mode" value="{{ $mode }}">

    @if($mode === 'dari_pdf')
    <aside class="preview card">
        <label class="field">
            <span>Form PDF dari pengaju</span>
            <input type="file" name="sumber_pdf" accept="application/pdf" id="sumber_pdf">
        </label>
        <iframe id="pdf-preview" title="Pratinjau form"
                @if($p->sumber_pdf_path) src="{{ route('pengajuan.berkas', [$p, 'sumber']) }}" @endif></iframe>
        @unless($reader->isAutomatic())
            <p class="hint">Data dibaca manual: salin isi form ke kolom di sebelah kanan.</p>
        @endunless
    </aside>
    @endif

    <div class="form-main">
        <section class="card">
            <h3>Data pengajuan</h3>
            <div class="grid-4">
                <label class="field"><span>Tanggal permintaan</span>
                    <input type="date" name="tanggal" value="{{ old('tanggal', $tgl($p->tanggal)) }}" required id="tanggal"></label>
                <label class="field"><span>Diperlukan tanggal</span>
                    <input type="date" name="diperlukan_tanggal" value="{{ old('diperlukan_tanggal', $tgl($p->diperlukan_tanggal)) }}" required id="diperlukan"></label>
                <label class="field"><span>Permintaan dari</span>
                    <input name="permintaan_dari" value="{{ old('permintaan_dari', $p->permintaan_dari) }}" required list="list-unit"></label>
                <label class="field"><span>Sumber dana</span>
                    <select name="sumber_dana" id="sumber_dana">
                        @foreach(config('bendahara.sumber_dana') as $s)
                            <option @selected(old('sumber_dana', $p->sumber_dana) === $s)>{{ $s }}</option>
                        @endforeach
                    </select></label>
            </div>
            <datalist id="list-unit"><option>SMP SMK</option><option>SMP</option><option>SMK</option><option>ASRAMA</option></datalist>
            <label class="field"><span>Digunakan untuk (perihal)</span>
                <input name="digunakan_untuk" value="{{ old('digunakan_untuk', $p->digunakan_untuk) }}" required maxlength="200"
                       placeholder="mis. Biaya Makan 16 - 22 November 2026" id="digunakan_untuk"></label>
            <label class="field"><span>Alasan kebutuhan <small class="muted">(kosongkan = "Anggaran Untuk &lt;perihal&gt;")</small></span>
                <input name="alasan_kebutuhan" value="{{ old('alasan_kebutuhan', $p->alasan_kebutuhan) }}" maxlength="500"></label>
        </section>

        <section class="card">
            <div class="card-head">
                <h3>Rincian</h3>
                <button type="button" class="btn small" id="add-item">+ Baris</button>
            </div>
            <div class="table-wrap">
            <table class="table items" id="items">
                <thead><tr>
                    <th style="width:2.5rem">No</th><th>Jenis barang</th><th>Spesifikasi</th>
                    <th style="width:6rem">Volume</th><th style="width:7rem">Satuan</th>
                    <th style="width:10rem">Harga</th><th class="num" style="width:9rem">Jumlah</th><th style="width:2rem"></th>
                </tr></thead>
                <tbody></tbody>
                <tfoot><tr>
                    <th colspan="6" class="num">TOTAL</th><th class="num" id="total">Rp0</th><th></th>
                </tr></tfoot>
            </table>
            </div>
            <p class="muted terbilang" id="terbilang"></p>
        </section>

        <section class="card">
            <h3>Rekening tujuan</h3>
            <div class="grid-3">
                <label class="field"><span>Bank</span>
                    <input name="bank" value="{{ old('bank', $p->bank) }}" required placeholder="BSI / BCA / ..."></label>
                <label class="field"><span>Nomor rekening</span>
                    <input name="rekening_nomor" value="{{ old('rekening_nomor', $p->rekening_nomor) }}" required placeholder="(014) 5726259221"></label>
                <label class="field"><span>Atas nama</span>
                    <input name="rekening_nama" value="{{ old('rekening_nama', $p->rekening_nama) }}" required></label>
            </div>
            <div class="chips">
                <button type="button" class="chip" data-rek='{"bank":"BSI","rekening_nomor":"7202954884","rekening_nama":"Deni Aditya Warman"}'>BSI · Deni Aditya Warman</button>
                <button type="button" class="chip" data-rek='{"bank":"BCA","rekening_nomor":"(014) 5726259221","rekening_nama":"IDN EDU WISATA PT"}'>BCA · IDN EDU WISATA PT (katering)</button>
            </div>
        </section>

        <section class="card" id="rka-section">
            <h3>Kesesuaian anggaran RKA</h3>
            <div class="seg">
                <label><input type="radio" name="rka_mode" value="rka" @checked(old('rka_mode', $p->rka_mode) !== 'non_rka')> Pakai RKA</label>
                <label><input type="radio" name="rka_mode" value="non_rka" @checked(old('rka_mode', $p->rka_mode) === 'non_rka')> Non RKA</label>
                <span class="muted" id="titipan-note" hidden>Sumber Titipan selalu Non RKA.</span>
            </div>

            <div id="rka-box">
                <input type="hidden" name="rka_tab" id="rka_tab" value="{{ old('rka_tab', $p->rka_tab) }}">
                <input type="hidden" name="rka_row" id="rka_row" value="{{ old('rka_row', $p->rka_row) }}">
                <div class="grid-2">
                    <label class="field"><span>Cari di RKA (bulan ini &amp; bulan lalu)</span>
                        <span class="input-btn">
                            <input id="rka-q" placeholder="kata kunci, mis. biaya makan pekan 3">
                            <button type="button" class="btn small" id="rka-search">Cari</button>
                        </span></label>
                    <label class="field"><span>Kode anggaran RKA</span>
                        <span class="input-btn">
                            <input name="rka_kode" id="rka_kode" value="{{ old('rka_kode', $p->rka_kode) }}" placeholder="RKA/IDN-SLO/2026/XI/041">
                            <button type="button" class="btn small" id="rka-check">Cek</button>
                        </span></label>
                </div>
                <div id="rka-results" class="rka-results"></div>
                <div id="rka-detail" class="rka-detail"></div>
            </div>
        </section>

        <section class="card">
            <h3>Tanda tangan &amp; lampiran</h3>
            <div class="grid-2">
                <label class="field"><span>Kolom tanda tangan ketiga</span>
                    <select name="ttd_ketiga">
                        @foreach([
                            'auto' => 'Otomatis (Direktur Pendidikan bila > '.\App\Support\Rupiah::format(config('bendahara.batas_ttd_direktur')).')',
                            'none' => 'Tidak ada',
                            'direktur' => 'Disetujui: Direktur Pendidikan (Syawal Tanjung)',
                            'kabid_sdm' => 'Diverifikasi: Kepala Bidang SDM (Boby Wahyu Saputra)',
                        ] as $v => $label)
                            <option value="{{ $v }}" @selected(old('ttd_ketiga', $p->ttd_ketiga) === $v)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                <label class="field"><span>Gabungkan lampiran di belakang form (PDF/JPG/PNG)</span>
                    <input type="file" name="lampiran[]" multiple accept="application/pdf,image/png,image/jpeg"></label>
            </div>
            @if($p->lampiran_files)
                <ul class="plain files">
                    @foreach($p->lampiran_files as $i => $f)
                        <li>
                            <a href="{{ route('pengajuan.berkas', [$p, 'lampiran', $i]) }}" target="_blank">{{ $f['name'] }}</a>
                            <label class="muted"><input type="checkbox" name="hapus_lampiran[]" value="{{ $i }}"> hapus</label>
                        </li>
                    @endforeach
                </ul>
            @endif
            <div class="grid-2">
                <label class="field"><span>Teks lampiran di bawah tanda tangan <small class="muted">(opsional)</small></span>
                    <input name="lampiran_teks" value="{{ old('lampiran_teks', $p->lampiran_teks) }}" placeholder="Lampiran monthly report IDN Hebat November 2026:"></label>
                <label class="field"><span>Link lampiran</span>
                    <input type="url" name="lampiran_link" value="{{ old('lampiran_link', $p->lampiran_link) }}" placeholder="https://..."></label>
            </div>
        </section>

        <div class="form-actions">
            <button class="btn primary">{{ $p->exists ? 'Simpan perubahan' : 'Simpan draft' }}</button>
            <span class="muted">Belum ada yang ditulis ke Google Sheets sampai Anda menekan "Proses" di halaman berikutnya.</span>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
    window.PENGAJUAN = {
        items: @json(array_values($items)),
        rkaSearchUrl: @json(route('rka.search')),
        rkaKodeUrl: @json(route('rka.kode')),
        batasDirektur: {{ (int) config('bendahara.batas_ttd_direktur') }},
    };
</script>
<script src="{{ asset('js/pengajuan.js') }}?v=1"></script>
@endpush
