@extends('layouts.app')
@section('title', $p->digunakan_untuk)

@use('App\Support\Rupiah')
@use('App\Support\TanggalIndonesia')
@php
    $rka = $plan['rka'] ?? null;
    $nomorPlan = $plan['nomor'] ?? null;
@endphp

@section('hero')
    <div class="hero-row">
        <div>
            <p class="kicker mono">{{ $p->nomor ?? 'Belum bernomor' }}</p>
            <h1 class="hero-title">{{ $p->digunakan_untuk }}</h1>
            <p class="lead">{{ TanggalIndonesia::denganHari($p->tanggal) }} · {{ $p->sumber_dana }} · <strong>{{ $p->totalRupiah() }}</strong></p>
        </div>
        <div class="hero-actions">
            <a class="btn glass" href="{{ route('pengajuan.edit', $p) }}">Ubah</a>
            @if($p->isProcessed())
                <a class="btn primary" href="{{ route('pengajuan.pdf', [$p, 'unduh' => 1]) }}">
                    <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0-4-4m4 4 4-4M5 20h14"/></svg>Unduh PDF</a>
            @else
                <form method="post" action="{{ route('pengajuan.proses', $p) }}"
                      onsubmit="return confirm('Tulis ke sheet Nomor Pengajuan{{ $p->isNonRka() ? '' : ' dan RKA' }} sekarang?')">
                    @csrf
                    <button class="btn primary" @disabled($planError)>{{ $p->processed_sheet_at ? 'Lanjutkan proses RKA' : 'Proses' }}
                        <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m0 0-6-6m6 6-6 6"/></svg></button>
                </form>
            @endif
        </div>
    </div>
@endsection

@php
    $langkah = [
        ['Data pengajuan', $p->total > 0 && $p->digunakan_untuk !== ''],
        ['Kode RKA', $p->isNonRka() || filled($p->rka_kode)],
        ['Tulis ke Sheets', $p->isProcessed()],
        ['Unduh PDF', $p->isProcessed() && $p->pdf_generated_at && $p->processed_sheet_at && $p->pdf_generated_at->gte($p->processed_sheet_at)],
    ];
    $aktif = collect($langkah)->search(fn ($l) => ! $l[1]);
    $aktif = $aktif === false ? 3 : $aktif;
@endphp

@section('content')
<div class="card">
    <ol class="stepper" aria-label="Status pengajuan">
        @foreach($langkah as $i => [$label, $selesai])
            <li @class(['done' => $selesai && $i !== $aktif, 'active' => $i === $aktif])>
                <span class="num-dot">{{ $selesai && $i !== $aktif ? '✓' : $i + 1 }}</span><span class="lbl">{{ $label }}</span>
            </li>
        @endforeach
    </ol>
</div>

@if($p->catatan_proses)
    <div class="flash warn"><strong>Catatan proses terakhir:</strong><br>{!! nl2br(e($p->catatan_proses)) !!}</div>
@endif

<div class="grid-2 top">
    <section class="card">
        <h3>Rencana penulisan ke Google Sheets</h3>
        @if($planError)
            <p class="error">Tidak bisa membaca Google Sheets: {{ $planError }}</p>
        @elseif($plan)
            <table class="kv">
                <tr><th>Nomor pengajuan</th>
                    <td class="mono">{{ $nomorPlan['nomor'] }}
                        @if($p->processed_sheet_at)<span class="badge ok">tertulis</span>
                        @elseif($nomorPlan['nomor_terakhir'])<small class="muted">(terakhir {{ $nomorPlan['nomor_terakhir'] }})</small>@endif
                    </td></tr>
                <tr><th>Baris sheet {{ config('bendahara.sheets.nomor_pengajuan.tab') }}</th><td>{{ $nomorPlan['row'] }}</td></tr>
                <tr><th>Rekening</th><td>{{ $p->rekeningSheet() }}</td></tr>
                <tr><th>Nominal</th><td>{{ $p->totalRupiah() }}</td></tr>
            </table>

            <h4>RKA</h4>
            @if($p->isNonRka())
                <p><span class="badge">Non RKA</span> RKA tidak ditulis.</p>
            @elseif($rka)
                <table class="kv">
                    <tr><th>Kode</th><td class="mono">{{ $p->rka_kode }} <span class="badge">{{ $rka['tab'] ?? $p->rka_tab }}</span>
                        <small class="muted">{{ $p->rka_row ? 'ditulis di baris '.$p->rka_row : 'baris otomatis' }}</small></td></tr>
                    @isset($rka['pagu'])
                    <tr><th>Pagu</th><td>{{ Rupiah::format($rka['pagu']) }}</td></tr>
                    <tr><th>Total terpakai</th><td>{{ Rupiah::format($rka['terpakai']) }}</td></tr>
                    <tr><th>Nilai pengajuan</th><td>{{ $p->totalRupiah() }}</td></tr>
                    <tr><th>Sisa</th><td @class(['neg' => $rka['sisa'] < 0])><strong>{{ Rupiah::format($rka['sisa']) }}</strong>
                        <span @class(['badge', 'ok' => $rka['status'] === 'sesuai', 'err' => $rka['status'] === 'melebihi'])>{{ $rka['status'] === 'melebihi' ? 'Melebihi RKA' : 'Sesuai RKA' }}</span></td></tr>
                    @endisset
                    @if(! empty($rka['keterangan']))
                        <tr><th>Ditulis di</th><td>{{ $rka['keterangan'] }} @if($p->processed_rka_at)<span class="badge ok">tertulis</span>@endif</td></tr>
                    @endif
                    @if(! empty($rka['cells']))
                        <tr><th>Sel</th><td class="mono small">@foreach($rka['cells'] as $a1 => $v){{ $a1 }} = {{ $v }}<br>@endforeach</td></tr>
                    @endif
                </table>
            @endif

            @if($plan['warnings'])
                <div class="flash warn"><ul>@foreach($plan['warnings'] as $w)<li>{{ $w }}</li>@endforeach</ul></div>
            @endif
        @endif
    </section>

    <section class="card">
        <div class="card-head">
            <h3>Form PDF</h3>
            <div class="actions">
                <a class="btn small" href="{{ route('pengajuan.pdf', $p) }}" target="_blank">{{ $p->isProcessed() ? 'Lihat' : 'Pratinjau' }}</a>
                <form method="post" action="{{ route('pengajuan.pdf.buat', $p) }}">@csrf<button class="btn small">Buat ulang</button></form>
            </div>
        </div>
        <p class="muted small">{{ $p->namaFile() }}
            @if($p->pdf_generated_at) · dibuat {{ $p->pdf_generated_at->format('d/m/Y H:i') }} @endif</p>
        @if($p->mode === 'dari_pdf')
            <p class="hint">Diisi langsung di atas form asli dari pengaju{{ $p->isProcessed() ? '' : '. Pratinjau belum berisi nomor & angka RKA; terisi otomatis setelah Proses' }}.</p>
        @elseif(! $p->isProcessed())
            <p class="hint">Pratinjau dibuat tanpa nomor{{ $p->isNonRka() ? '' : ' dan angka RKA' }}; setelah diproses PDF dibuat ulang otomatis.</p>
        @endif
        <table class="kv">
            <tr><th>Rekening</th><td>{{ $p->bank }}<br>{{ $p->rekening_nomor }}<br>A/N {{ $p->rekening_nama }}</td></tr>
            <tr><th>Tanda tangan</th><td>
                @if($p->mode === 'dari_pdf')
                    Ditempel di kolom yang ada di form (yang belum bertanda tangan)
                @else
                    Bendahara, Kepala Unit{{ ($k = $p->ttdKetigaEfektif()) ? ', '.config("bendahara.penandatangan.$k.jabatan") : '' }}
                @endif
            </td></tr>
            @if($p->lampiran_files)
                <tr><th>Lampiran</th><td>@foreach($p->lampiran_files as $i => $f)<a href="{{ route('pengajuan.berkas', [$p, 'lampiran', $i]) }}" target="_blank">{{ $f['name'] }}</a><br>@endforeach</td></tr>
            @endif
            @if($p->sumber_pdf_path)
                <tr><th>Form asli</th><td><a href="{{ route('pengajuan.berkas', [$p, 'sumber']) }}" target="_blank">form-asli.pdf</a></td></tr>
            @endif
        </table>
    </section>
</div>

<section class="card">
    <h3>Rincian</h3>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>No</th><th>Jenis</th><th>Spesifikasi</th><th>Volume</th><th>Satuan</th><th class="num">Harga</th><th class="num">Jumlah</th></tr></thead>
        <tbody>
        @foreach($p->items as $i => $it)
            <tr><td>{{ $i + 1 }}</td><td>{{ $it->jenis }}</td><td>{{ $it->spesifikasi }}</td><td>{{ $it->volumeText() }}</td>
                <td>{{ $it->satuan }}</td><td class="num">{{ Rupiah::format($it->harga) }}</td><td class="num">{{ Rupiah::format($it->jumlah) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr><th colspan="6" class="num">TOTAL</th><th class="num">{{ $p->totalRupiah() }}</th></tr></tfoot>
    </table>
    </div>
    <p class="muted terbilang">{{ \App\Support\Terbilang::rupiah($p->total) }}</p>
</section>

<form method="post" action="{{ route('pengajuan.destroy', $p) }}" class="danger-zone"
      onsubmit="return confirm('Hapus pengajuan ini dari aplikasi? Sheet Google tidak diubah.')">
    @csrf @method('DELETE')
    <button class="link danger">Hapus dari aplikasi</button>
</form>
@endsection
