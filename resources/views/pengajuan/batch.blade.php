@extends('layouts.app')
@section('title', 'Proses sekaligus')

@use('App\Support\Rupiah')

@section('content')
<div class="page-head">
    <div style="max-width: 680px">
        <h1>Proses beberapa pengajuan</h1>
        <p class="muted">Pilih kode RKA tiap pengajuan (saran diambil otomatis dari RKA bulan ini), lalu proses sekaligus.
            Perlu mengoreksi data? Buka "Ubah" di barisnya.</p>
    </div>
    <a class="btn" href="{{ route('pengajuan.create', ['mode' => 'dari_pdf']) }}">+ Unggah form lagi</a>
</div>

@if(! empty($catatan['umum']))
    <div class="flash warn">@foreach($catatan['umum'] as $c)<p>{{ $c }}</p>@endforeach</div>
@endif
@if(! empty($catatan['gagal']))
    <div class="flash err"><strong>Tidak terbaca:</strong><ul>@foreach($catatan['gagal'] as $g)<li>{{ $g }}</li>@endforeach</ul></div>
@endif

@if($list->isEmpty())
    <div class="card"><p class="muted empty">Tidak ada pengajuan untuk diproses.</p></div>
@else
<form method="post" action="{{ route('pengajuan.batch.proses') }}" class="batch-form" enctype="multipart/form-data">
    @csrf
    <section class="card flush">
        <div class="card-bar">
            <label class="cek"><input type="checkbox" id="pilih-semua" checked> Pilih semua untuk diproses</label>
            <span class="small muted">{{ $list->count() }} pengajuan · total {{ Rupiah::format((int) $list->sum('total')) }}</span>
        </div>
        @foreach($list as $p)
            @php($h = $hasil[$p->id] ?? null)
            <input type="hidden" name="id[]" value="{{ $p->id }}">
            <article @class(['batch-baris', 'berhasil' => $h && $h['ok'] && $p->isProcessed(), 'gagal' => $h && ! $h['ok']])
                     data-saran-baris data-cari="{{ $p->mode === 'tunjangan' ? \App\Http\Controllers\TunjanganController::cariRka($p->meta['tunjangan']['jenis'] ?? '') : $p->digunakan_untuk }}" data-tanggal="{{ $p->tanggal->format('Y-m-d') }}" data-total="{{ $p->total }}">
                <div class="batch-info">
                    <label class="cek">
                        <input type="checkbox" name="proses[{{ $p->id }}]" value="1" data-pilih @checked(! $p->isProcessed()) @disabled($p->isProcessed())>
                        <span class="sr-only">Proses {{ $p->digunakan_untuk }}</span>
                    </label>
                    <div>
                        <h3>{{ $p->digunakan_untuk ?: '(perihal belum terbaca)' }}</h3>
                        <p class="muted small">{{ $p->bank }} a.n {{ $p->rekening_nama }} · {{ $p->sumber_dana }} · {{ $p->items->count() }} rincian</p>
                        @foreach($catatan[$p->id] ?? [] as $c)<p class="batch-catatan">{{ $c }}</p>@endforeach
                        <div class="batch-lampiran">
                            @if($p->lampiran_files)
                                <p class="small muted">Lampiran: @foreach($p->lampiran_files as $i => $f)<a href="{{ \App\Support\Lampiran::adalahLink($f) ? $f['url'] : route('pengajuan.berkas', [$p, 'lampiran', $i]) }}" target="_blank" rel="noopener">{{ $f['name'] }}</a>@if(! $loop->last), @endif @endforeach</p>
                            @endif
                            <label class="small"><span>+ Lampiran</span>
                                <input type="file" name="lampiran[{{ $p->id }}][]" multiple accept="application/pdf,image/png,image/jpeg" aria-label="Lampiran {{ $p->digunakan_untuk }}"></label>
                            <label class="small"><span>+ Link</span>
                                <input type="text" name="lampiran_tautan[{{ $p->id }}]" placeholder="Judul | https://… (pisahkan beberapa link dengan ;)" aria-label="Link lampiran {{ $p->digunakan_untuk }}"></label>
                        </div>
                        @if($h)<p @class(['batch-hasil', 'ok' => $h['ok'], 'err' => ! $h['ok']])>{{ $h['pesan'] }}</p>@endif
                    </div>
                    <div class="batch-nominal">
                        <strong>{{ $p->totalRupiah() }}</strong>
                        <a class="small" href="{{ $p->mode === 'tunjangan' ? route('tunjangan.edit', $p) : route('pengajuan.edit', $p) }}" target="_blank">Ubah ↗</a>
                    </div>
                </div>
                <div class="batch-rka">
                    @if($p->isProcessed())
                        <div class="batch-selesai">
                            <span class="badge ok">Diproses · {{ $p->nomor }}</span>
                            <a class="small" href="{{ route('pengajuan.pdf', [$p, 'unduh' => 1]) }}">Unduh PDF</a>
                        </div>
                    @elseif($p->sumber_dana === 'Titipan')
                        <input type="hidden" name="rka_mode[{{ $p->id }}]" value="non_rka">
                        <span class="badge">Non RKA (Titipan)</span>
                    @else
                        <select name="rka_mode[{{ $p->id }}]" data-mode aria-label="Jenis anggaran">
                            <option value="rka" @selected($p->rka_mode !== 'non_rka')>Pakai RKA</option>
                            <option value="non_rka" @selected($p->rka_mode === 'non_rka')>Non RKA</option>
                        </select>
                        <label class="sr-only" for="kode-{{ $p->id }}">Kode RKA</label>
                        <input id="kode-{{ $p->id }}" name="rka_kode[{{ $p->id }}]" value="{{ $p->rka_kode }}" placeholder="RKA/IDN-SLO/2026/XII/…" data-kode>
                        <div class="saran" data-saran><span class="muted small">Mencari saran RKA…</span></div>
                    @endif
                </div>
            </article>
        @endforeach
    </section>
    <div class="form-actions">
        <button class="btn primary" id="tombol-proses">Proses yang dipilih</button>
        <span class="muted">Ditulis ke sheet Nomor Pengajuan & RKA, lalu form PDF dibuat. Yang tidak dicentang hanya disimpan pilihan RKA-nya.</span>
    </div>
</form>
@endif
@endsection

@push('scripts')
<meta name="rka-search" content="{{ route('rka.search') }}">
<script src="{{ asset('js/saran-rka.js') }}?v=1"></script>
<script>
(function () {
    var semua = document.getElementById('pilih-semua');
    var pilih = document.querySelectorAll('[data-pilih]:not(:disabled)');
    if (semua) semua.addEventListener('change', function () { pilih.forEach(function (c) { c.checked = semua.checked; }); });
    var form = document.querySelector('.batch-form');
    if (form) form.addEventListener('submit', function () {
        var t = document.getElementById('tombol-proses');
        t.disabled = true; t.textContent = 'Memproses… jangan tutup halaman';
    });
})();
</script>
@endpush
