@extends('layouts.app')
@section('title', $p->digunakan_untuk)

@use('App\Support\Rupiah')
@use('App\Support\TanggalIndonesia')
@php
    $rka = $plan['rka'] ?? null;
    $nomorPlan = $plan['nomor'] ?? null;
@endphp

@section('content')
<div class="page-head">
    <div>
        <p class="muted mono">{{ $p->nomor ?? 'Belum bernomor' }}</p>
        <h1>{{ $p->digunakan_untuk }}</h1>
        <p class="muted">{{ TanggalIndonesia::denganHari($p->tanggal) }} · {{ $p->sumber_dana }} · {{ $p->totalRupiah() }}</p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('pengajuan.edit', $p) }}">Ubah</a>
    </div>
</div>

@if($p->isProcessed())
    <section class="card hasil-card">
        <span class="hasil-ikon"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg></span>
        <div class="hasil-teks">
            <strong>Selesai. File siap diunduh.</strong>
            <span>{{ $p->namaFile() }}</span>
        </div>
        <div class="actions">
            <a class="btn" href="{{ route('pengajuan.pdf', $p) }}" target="_blank">Lihat</a>
            <a class="btn primary" href="{{ route('pengajuan.pdf', [$p, 'unduh' => 1]) }}">
                <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
                Unduh PDF
            </a>
        </div>
    </section>
@else
    <section class="card hasil-card belum">
        <div class="hasil-teks">
            <strong>Satu langkah lagi: Proses</strong>
            <span>Nomor ditulis ke sheet Nomor Pengajuan{{ $p->isNonRka() ? '' : ' dan RKA' }}, lalu PDF dibuat dan siap diunduh.</span>
        </div>
        <form method="post" action="{{ route('pengajuan.proses', $p) }}"
              onsubmit="return confirm('Tulis ke sheet Nomor Pengajuan{{ $p->isNonRka() ? '' : ' dan RKA' }} sekarang?')">
            @csrf
            <button class="btn primary" @disabled($planError)>{{ $p->processed_sheet_at ? 'Lanjutkan proses RKA' : 'Proses & buat PDF' }}</button>
        </form>
    </section>
@endif

@if($p->catatan_proses)
    <div class="flash warn"><strong>Catatan proses terakhir:</strong><br>{!! nl2br(e($p->catatan_proses)) !!}</div>
@endif

<details class="card detail-lipat" @if(! $p->isProcessed()) open @endif>
    <summary>Detail pengajuan</summary>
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
                <tr><th>Lampiran</th><td>@foreach($p->lampiran_files as $i => $f)@php($link = \App\Support\Lampiran::adalahLink($f))<a href="{{ $link ? $f['url'] : route('pengajuan.berkas', [$p, 'lampiran', $i]) }}" target="_blank" rel="noopener">{{ $f['name'] }}</a>@if($link) <small class="muted">(link)</small>@endif<br>@endforeach</td></tr>
            @endif
            @if($p->sumber_pdf_path)
                <tr><th>Form asli</th><td><a href="{{ route('pengajuan.berkas', [$p, 'sumber']) }}" target="_blank">form-asli.pdf</a></td></tr>
            @endif
        </table>
    </section>
</div>

@if(! empty($p->meta['kuitansi']))
<section class="card">
    <h3>Kuitansi simpanan ({{ count($p->meta['kuitansi']) }})</h3>
    <div class="table-wrap">
    <table class="table compact">
        <thead><tr><th>No</th><th>Nama lengkap (kuitansi)</th><th>Nama di form</th><th>No. kuitansi</th><th>Tanggal</th><th>Produk</th><th class="num">Jumlah</th></tr></thead>
        <tbody>
        @foreach($p->meta['kuitansi'] as $i => $k)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $k['nama'] }}</td>
                <td>{{ $k['nama_form'] }}</td>
                <td class="mono">{{ $k['nomor'] }}</td>
                <td>{{ $k['tanggal'] }}</td>
                <td>{{ $k['kode_produk'] }} @if($k['jenis'] === 'setoran')<span class="badge err">Setoran</span>@endif</td>
                <td class="num">{{ Rupiah::format($k['jumlah']) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</section>
@endif

<section class="card">
    <h3>Rincian</h3>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>No</th><th>Jenis</th><th>Spesifikasi</th><th>Volume</th><th>Satuan</th><th class="num">Harga</th><th class="num">Jumlah</th></tr></thead>
        <tbody>
        @foreach($p->items as $i => $it)
            <tr><td>{{ $i + 1 }}</td><td>{{ $it->jenis }}</td><td>{!! nl2br(e($it->spesifikasi)) !!}</td><td>{{ $it->volumeText() }}</td>
                <td>{{ $it->satuan }}</td><td class="num">{{ Rupiah::format($it->harga) }}</td><td class="num">{{ Rupiah::format($it->jumlah) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr><th colspan="6" class="num">TOTAL</th><th class="num">{{ $p->totalRupiah() }}</th></tr></tfoot>
    </table>
    </div>
    <p class="muted terbilang">{{ \App\Support\Terbilang::rupiah($p->total) }}</p>
</section>

</details>

<form method="post" action="{{ route('pengajuan.destroy', $p) }}" class="danger-zone"
      onsubmit="return confirm('Hapus pengajuan ini dari aplikasi? Sheet Google tidak diubah.')">
    @csrf @method('DELETE')
    <button class="link danger">Hapus dari aplikasi</button>
</form>
@endsection
