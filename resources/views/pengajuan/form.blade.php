@extends('layouts.app')
@section('title', $p->exists ? 'Ubah pengajuan' : 'Buat pengajuan')

@php
    $mode = old('mode', $p->mode ?? 'baru');
    $items = old('items', $items);
    if (! $items) { $items = [['jenis' => '', 'spesifikasi' => '', 'volume' => 1, 'satuan' => '', 'harga' => '']]; }
    $tgl = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
    // Bagian koreksi dibuka bila ada data penting yang belum terbaca atau validasi gagal.
    $perluKoreksi = $errors->any() || blank($p->digunakan_untuk) || blank($p->bank) || blank($p->rekening_nama)
        || blank($p->rekening_nomor) || ! $p->total;
@endphp

@section('hero')
    <div class="hero-row">
        <div>
            <p class="kicker">{{ $mode === 'dari_pdf' ? 'Form PDF masuk' : 'Pengajuan dana' }}</p>
            <h1 class="hero-title">
                @if($mode === 'dari_pdf')
                    {{ $p->digunakan_untuk ?: 'Proses form PDF masuk' }}
                @else
                    {{ $p->exists ? 'Ubah pengajuan' : 'Buat pengajuan baru' }}
                @endif
            </h1>
            <p class="lead">
                @if($mode === 'dari_pdf')
                    Periksa hasil baca form, pilih kode RKA, lalu simpan. Saat diproses, nomor, angka RKA, status, dan tanda tangan diisi langsung di atas form asli.
                @else
                    Isi data pengajuan. Nomor FPA dan data RKA diisi otomatis saat diproses.
                @endif
            </p>
        </div>
        @if($p->exists)
            <div class="hero-actions"><a class="btn glass" href="{{ route('pengajuan.show', $p) }}">Batal</a></div>
        @endif
    </div>
@endsection

@section('content')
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
            <span>Ganti file form <small class="muted">(opsional)</small></span>
            <input type="file" name="sumber_pdf" accept="application/pdf" id="sumber_pdf">
        </label>
        <iframe id="pdf-preview" title="Pratinjau form"
                @if($p->sumber_pdf_path) src="{{ route('pengajuan.berkas', [$p, 'sumber']) }}" @endif></iframe>
    </aside>
    @endif

    <div class="form-main">
        @if($mode === 'dari_pdf')
            @include('pengajuan._ringkasan')
            @include('pengajuan._rka')
            <details class="card koreksi" @if($perluKoreksi) open @endif>
                <summary>Koreksi data hasil baca <small class="muted">(buka bila ada yang salah terbaca)</small></summary>
                @include('pengajuan._data')
            </details>
        @else
            @include('pengajuan._data')
            @include('pengajuan._rka')
        @endif
        <section class="card">
            <h3>{{ $mode === 'dari_pdf' ? 'Lampiran tambahan' : 'Tanda tangan & lampiran' }}</h3>
            <div class="grid-2">
                @if($mode === 'dari_pdf')
                <input type="hidden" name="ttd_ketiga" value="{{ old('ttd_ketiga', $p->ttd_ketiga ?? 'auto') }}">
                @else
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
                @endif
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
            @unless($mode === 'dari_pdf')
            <div class="grid-2">
                <label class="field"><span>Teks lampiran di bawah tanda tangan <small class="muted">(opsional)</small></span>
                    <input name="lampiran_teks" value="{{ old('lampiran_teks', $p->lampiran_teks) }}" placeholder="Lampiran monthly report IDN Hebat November 2026:"></label>
                <label class="field"><span>Link lampiran</span>
                    <input type="url" name="lampiran_link" value="{{ old('lampiran_link', $p->lampiran_link) }}" placeholder="https://..."></label>
            </div>
            @endunless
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
