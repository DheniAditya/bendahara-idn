@extends('layouts.app')
@section('title', 'Semua alat')

@section('content')
<div class="alat-hero">
    <h1>Bendahara Tools</h1>
    <p class="muted">Pilih alat, proses, lalu unduh filenya. {{ \App\Support\TanggalIndonesia::denganHari(now()) }} · {{ \App\Support\HijriahOnline::format(now()) }}</p>
    <label class="alat-cari">
        <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <span class="sr-only">Cari alat</span>
        <input type="search" placeholder="Cari" data-alat-cari autocomplete="off">
    </label>
</div>

<div class="alat-grid" data-alat-grid>
    @foreach(config('alat') as $i => $a)
        <div class="alat-kartu" data-alat="{{ $a['kunci'] }}" data-urut="{{ $i }}"
             data-teks="{{ mb_strtolower($a['judul'].' '.$a['ringkas'].' '.$a['cari']) }}">
            <a href="{{ route($a['route'], $a['params']) }}" class="alat-link">
                <span class="alat-ikon" style="--warna: {{ $a['warna'] }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true">{!! $a['ikon'] !!}</svg>
                </span>
                <strong>{{ $a['judul'] }}</strong>
                <small>{{ $a['ringkas'] }}</small>
            </a>
            <button type="button" class="alat-bintang" data-bintang aria-pressed="false" title="Sematkan di depan" aria-label="Sematkan {{ $a['judul'] }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/></svg>
            </button>
        </div>
    @endforeach
</div>
<p class="muted empty" data-alat-kosong hidden>Tidak ada alat yang cocok.</p>
@endsection

@push('scripts')
<script>
(function () {
    var grid = document.querySelector('[data-alat-grid]');
    var kartu = Array.prototype.slice.call(grid.querySelectorAll('[data-alat]'));
    var bintang = [];
    try { bintang = JSON.parse(localStorage.getItem('alat-bintang') || '[]'); } catch (e) {}

    function susun() {
        kartu.sort(function (a, b) {
            var fa = bintang.indexOf(a.dataset.alat) > -1 ? 0 : 1;
            var fb = bintang.indexOf(b.dataset.alat) > -1 ? 0 : 1;
            return fa - fb || a.dataset.urut - b.dataset.urut;
        }).forEach(function (k) {
            var aktif = bintang.indexOf(k.dataset.alat) > -1;
            k.classList.toggle('disematkan', aktif);
            k.querySelector('[data-bintang]').setAttribute('aria-pressed', aktif ? 'true' : 'false');
            grid.appendChild(k);
        });
    }

    kartu.forEach(function (k) {
        k.querySelector('[data-bintang]').addEventListener('click', function () {
            var i = bintang.indexOf(k.dataset.alat);
            if (i > -1) bintang.splice(i, 1); else bintang.push(k.dataset.alat);
            try { localStorage.setItem('alat-bintang', JSON.stringify(bintang)); } catch (e) {}
            susun();
        });
    });

    var cari = document.querySelector('[data-alat-cari]');
    var kosong = document.querySelector('[data-alat-kosong]');
    cari.addEventListener('input', function () {
        var q = cari.value.trim().toLowerCase(), ada = 0;
        kartu.forEach(function (k) {
            var cocok = !q || q.split(/\s+/).every(function (w) { return k.dataset.teks.indexOf(w) > -1; });
            k.hidden = !cocok;
            if (cocok) ada++;
        });
        kosong.hidden = ada > 0;
    });
    cari.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        var pertama = kartu.filter(function (k) { return !k.hidden; })[0];
        if (pertama) location.href = pertama.querySelector('a').href;
    });

    susun();
})();
</script>
@endpush
