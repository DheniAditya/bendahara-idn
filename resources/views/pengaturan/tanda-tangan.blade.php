@extends('layouts.app')
@section('title', 'Tanda Tangan')

@section('content')
<div class="page-head">
    <div style="max-width: 640px">
        <p class="muted mono">PENGATURAN</p>
        <h1>Tanda Tangan</h1>
        <p class="muted">Tanda tangan yang ditempel ke form pengajuan. Ganti satu per satu dengan unggah gambar, atau ambil ulang semuanya dari folder Drive.</p>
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
    <section @class(['card ttd-card', 'ada' => $t['ada'], 'kosong' => ! $t['ada']])>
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
        <p class="ttd-meta">
            @if($t['diubah'])Diperbarui {{ \App\Support\TanggalIndonesia::panjang((new DateTimeImmutable('@'.$t['diubah']))->setTimezone(new DateTimeZone(config('app.timezone', 'Asia/Jakarta')))) }} · @endif
            Kata kunci file Drive: <strong>{{ implode(', ', $t['kata_kunci']) }}</strong>
        </p>

        <form method="post" action="{{ route('pengaturan.ttd.unggah', $key) }}" enctype="multipart/form-data" id="unggah-{{ $key }}" class="ttd-aksi">
            @csrf
            <label class="sr-only" for="ttd-{{ $key }}">Gambar tanda tangan {{ $t['nama'] }}</label>
            <input id="ttd-{{ $key }}" type="file" name="gambar" accept="image/png,image/jpeg,image/webp" required>
            <button class="btn primary">{{ $t['ada'] ? 'Ganti' : 'Simpan' }}</button>
        </form>
        <div class="ttd-bawah">
            <label class="cek small"><input type="hidden" name="hapus_latar" value="0" form="unggah-{{ $key }}"><input type="checkbox" name="hapus_latar" value="1" form="unggah-{{ $key }}" checked> Hapus latar putih otomatis</label>
            @if($t['ada'])
            <form method="post" action="{{ route('pengaturan.ttd.hapus', $key) }}" onsubmit="return confirm('Hapus tanda tangan {{ addslashes($t['nama']) }} dari aplikasi?')">
                @csrf @method('DELETE')
                <button class="btn small danger-soft">
                    <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
                    Hapus
                </button>
            </form>
            @endif
        </div>
    </section>
@endforeach
</div>
@endsection
