@extends('layouts.app')
@section('title', 'Tanda Tangan')

@section('content')
<div class="page-head">
    <div>
        <p class="muted mono">PENGATURAN</p>
        <h1>Tanda Tangan</h1>
        <p class="muted">Tanda tangan yang ditempel ke form pengajuan. Ganti dengan mengunggah gambar baru, atau ambil ulang semuanya dari folder Drive.</p>
    </div>
    <form method="post" action="{{ route('ttd.refresh') }}" onsubmit="return confirm('Ambil ulang semua tanda tangan dari folder Drive?\n\nTanda tangan yang cocok dengan nama file di Drive akan menimpa yang tersimpan sekarang, termasuk yang Anda unggah manual.')">
        @csrf
        <button class="btn">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>
            Ambil ulang dari Drive
        </button>
    </form>
</div>

<div class="ttd-grid">
@foreach($daftar as $key => $t)
    <section class="card ttd-card">
        <div class="card-head">
            <div>
                <h3>{{ $t['nama'] }}</h3>
                <p class="muted peran">{{ trim($t['jabatan'], '()') }} · kolom "{{ rtrim($t['judul'], ',') }}"</p>
            </div>
            @if($t['ada'])
                <span class="badge ok">Tersimpan</span>
            @else
                <span class="badge warn">Belum ada</span>
            @endif
        </div>

        <div class="ttd-preview">
            @if($t['ada'])
                <img src="{{ route('pengaturan.ttd.gambar', ['key' => $key, 'v' => $t['diubah']]) }}" alt="Tanda tangan {{ $t['nama'] }}">
            @else
                <span class="kosong">Belum ada tanda tangan</span>
            @endif
        </div>
        <p class="hint" style="margin: -6px 0 0">
            @if($t['diubah'])Diperbarui {{ \App\Support\TanggalIndonesia::panjang((new DateTimeImmutable('@'.$t['diubah']))->setTimezone(new DateTimeZone(config('app.timezone', 'Asia/Jakarta')))) }}. @endif
            File Drive dengan nama berisi: <strong>{{ implode(', ', $t['kata_kunci']) }}</strong>.
        </p>

        <form method="post" action="{{ route('pengaturan.ttd.unggah', $key) }}" enctype="multipart/form-data" class="ttd-unggah">
            @csrf
            <div class="baris">
                <label class="sr-only" for="ttd-{{ $key }}">Gambar tanda tangan {{ $t['nama'] }}</label>
                <input id="ttd-{{ $key }}" type="file" name="gambar" accept="image/png,image/jpeg,image/webp" required>
                <button class="btn primary small">{{ $t['ada'] ? 'Ganti' : 'Simpan' }}</button>
            </div>
            <label class="cek"><input type="hidden" name="hapus_latar" value="0"><input type="checkbox" name="hapus_latar" value="1" checked> Hapus latar putih otomatis</label>
        </form>

        @if($t['ada'])
        <form method="post" action="{{ route('pengaturan.ttd.hapus', $key) }}" onsubmit="return confirm('Hapus tanda tangan {{ addslashes($t['nama']) }} dari aplikasi?')" style="margin: 0">
            @csrf @method('DELETE')
            <button class="link danger small">Hapus tanda tangan</button>
        </form>
        @endif
    </section>
@endforeach
</div>
@endsection
