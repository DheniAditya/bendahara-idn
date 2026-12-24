@extends('layouts.app')
@section('title', $teks['judul'])

@section('content')
<div class="page-head">
    <div style="max-width: 680px">
        <h1>{{ $teks['judul'] }}</h1>
        <p class="muted">{{ $teks['keterangan'] }}</p>
    </div>
</div>

<form method="post" action="{{ route($teks['route']) }}" enctype="multipart/form-data" class="form-main">
    @csrf
    <section class="card">
        <h3>1. {{ $teks['berkas'] }}</h3>
        <label class="dropzone" id="dropzone">
            <input type="file" name="berkas[]" accept="application/pdf,image/png,image/jpeg" required id="berkas" multiple>
            <strong>Pilih atau seret file ke sini</strong>
            <span class="muted" id="nama-file">PDF, JPG, atau PNG; boleh beberapa. Isinya dibaca otomatis untuk mengisi keperluan, rincian, dan rekening. Foto dan hasil scan dibaca lewat Google Drive.</span>
        </label>
        <div id="hasil-baca" class="hasil-baca" aria-live="polite" hidden></div>
        <div style="margin-top: 14px">
            @include('pengajuan._lampiran', ['judul' => 'Lampiran tambahan', 'catatan' => 'Mis. foto barang, surat jalan, atau berita acara. Digabung setelah '.mb_strtolower($teks['berkas']).'.'])
        </div>
    </section>

    <section class="card">
        <h3>2. Keperluan</h3>
        <label class="field"><span>{{ $teks['tanya'] }} <small class="muted">(terisi dari nota, boleh diubah)</small></span>
            @if($teks['awalan'])
            <div class="awalan"><span>{{ $teks['awalan'] }}</span>
                <input name="untuk" value="{{ old('untuk') }}" maxlength="180" placeholder="{{ $teks['contoh'] }}"></div>
            @else
            <input name="untuk" value="{{ old('untuk') }}" maxlength="180" placeholder="{{ $teks['contoh'] }}">
            @endif
        </label>
        <div class="grid-2">
            <label class="field"><span>Sumber dana <small class="muted">(ikut RKA, biasanya SPP)</small></span>
                <select name="sumber_dana">
                    @foreach(config('bendahara.sumber_dana') as $s)<option @selected(old('sumber_dana', 'SPP') === $s)>{{ $s }}</option>@endforeach
                </select></label>
            <label class="cek" style="align-self: end; min-height: 46px">
                <input type="hidden" name="ttd_direktur" value="0">
                <input type="checkbox" name="ttd_direktur" value="1" @checked(old('ttd_direktur'))>
                Tanda tangan sampai Direktur Pendidikan <small class="muted">(otomatis bila di atas {{ \App\Support\Rupiah::format(config('bendahara.batas_ttd_direktur')) }})</small>
            </label>
        </div>
    </section>

    <section class="card">
        <h3>3. Rekening tujuan</h3>
        <p class="muted small" id="rek-sumber" style="margin: -6px 0 12px" hidden></p>
        <div class="rek-pilih" style="margin: 0 0 14px">
            @if($rekeningTujuan->isNotEmpty())
            <label class="sr-only" for="rek-pilih">Pilih dari daftar rekening</label>
            <select id="rek-pilih" data-rek-pilih>
                <option value="">Pilih dari daftar rekening tersimpan…</option>
                @foreach($rekeningTujuan as $r)
                    <option value="{{ $r->id }}" data-rek='@json($r->untukForm())'>{{ $r->label() }} — {{ $r->nomor }}</option>
                @endforeach
            </select>
            @endif
            <a class="small" href="{{ route('pengaturan.rekening') }}" target="_blank">Kelola daftar rekening ↗</a>
        </div>
        <div class="grid-3">
            <label class="field"><span>Bank</span>
                <input name="bank" value="{{ old('bank') }}" placeholder="BSI"></label>
            <label class="field"><span>Nomor rekening</span>
                <input name="rekening_nomor" value="{{ old('rekening_nomor') }}"></label>
            <label class="field"><span>Atas nama</span>
                <input name="rekening_nama" value="{{ old('rekening_nama') }}"></label>
        </div>
    </section>

    <div class="form-actions">
        <button class="btn primary" id="tombol-buat">{{ $teks['tombol'] }}</button>
        <span class="muted">Berikutnya: periksa rincian hasil baca nota, pilih kode RKA, simpan, lalu proses.</span>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
    var input = document.getElementById('berkas'), zone = document.getElementById('dropzone');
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
    var pilih = document.querySelector('[data-rek-pilih]');
    if (pilih) pilih.addEventListener('change', function () {
        var o = pilih.selectedOptions[0];
        if (!o || !o.dataset.rek) return;
        var d = JSON.parse(o.dataset.rek);
        Object.keys(d).forEach(function (k) { var el = document.querySelector('[name="' + k + '"]'); if (el) { el.value = d[k]; delete el.dataset.auto; } });
        sumber.hidden = true;
    });

    // ---------- baca nota begitu file dipilih; kolom yang sudah diketik sendiri tidak ditimpa
    var kotak = document.getElementById('hasil-baca'), sumber = document.getElementById('rek-sumber');
    var hasil = new Map(), sibuk = false, nama = ['bank', 'rekening_nomor', 'rekening_nama'];
    var kolom = function (n) { return document.querySelector('[name="' + n + '"]'); };
    var kunci = function (f) { return f.name + '|' + f.size + '|' + f.lastModified; };
    var rupiah = function (n) { return (n < 0 ? '-' : '') + 'Rp' + Math.abs(Math.round(n)).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
    ['untuk'].concat(nama).forEach(function (n) { kolom(n).addEventListener('input', function () { delete kolom(n).dataset.auto; }); });
    function isi(n, v) {
        var el = kolom(n);
        if (el.value.trim() !== '' && !el.dataset.auto) return;
        el.value = v || '';
        if (v) el.dataset.auto = '1'; else delete el.dataset.auto;
    }
    function el(tag, kelas, teks) { var e = document.createElement(tag); if (kelas) e.className = kelas; if (teks != null) e.textContent = teks; return e; }
    function tampil() {
        var files = Array.from(input.files), total = 0, siap = [];
        kotak.hidden = !files.length;
        kotak.textContent = '';
        files.forEach(function (f) {
            var h = hasil.get(kunci(f)), d = el('div', 'baca-nota');
            var kepala = el('div', 'baca-kepala');
            kepala.appendChild(el('strong', '', f.name));
            kepala.appendChild(el('span', h && h.terbaca ? 'baca-total' : 'muted', !h ? 'Membaca nota…' : h.terbaca ? rupiah(h.total) : (h.galat || 'Isi nota tidak terbaca') + ', isi manual nanti'));
            d.appendChild(kepala);
            if (h && h.terbaca) {
                total += h.total; siap.push(h);
                var ul = el('ul');
                h.items.forEach(function (i) {
                    var li = el('li');
                    li.appendChild(el('span', '', (i.jenis || 'Satu baris') + (i.volume != 1 ? ' · ' + String(i.volume).replace('.', ',') + ' ' + i.satuan + ' × ' + rupiah(i.harga) : '')));
                    li.appendChild(el('span', 'mono', rupiah(i.volume * i.harga)));
                    ul.appendChild(li);
                });
                d.appendChild(ul);
            }
            kotak.appendChild(d);
        });
        if (files.length > 1 && siap.length) {
            var t = el('div', 'baca-kepala baca-jumlah');
            t.appendChild(el('strong', '', 'Total semua nota')); t.appendChild(el('span', 'baca-total', rupiah(total)));
            kotak.appendChild(t);
        }
        var lpj = siap.find(function (h) { return h.lpj && h.perihal; }), perihal = '';
        if (lpj) perihal = lpj.perihal;
        else if (siap.length === 1) perihal = siap[0].perihal;
        else if (siap.length) {
            var b = [];
            siap.forEach(function (h) { h.barang.forEach(function (x) { if (b.indexOf(x) < 0) b.push(x); }); });
            if (b.length) perihal = 'Pembelian ' + (b.length === 1 ? b[0] : b.length === 2 ? b[0] + ' dan ' + b[1] : b[0] + ', ' + b[1] + ', dan Lainnya');
        }
        isi('untuk', perihal.slice(0, 180));
        // Rekening diisi satu paket, dan hanya bila tidak ada bagian yang diketik sendiri.
        var manual = nama.some(function (n) { return kolom(n).value.trim() !== '' && !kolom(n).dataset.auto; });
        if (!manual) {
            var semua = files.map(function (f) { return hasil.get(kunci(f)); }).filter(function (h) { return h && h.rekening; });
            var r = (semua.find(function (h) { return h.lpj; }) || semua[0] || {}).rekening;
            nama.forEach(function (n) { isi(n, r ? r[n] : ''); });
            sumber.hidden = !r;
            if (r) sumber.textContent = 'Terisi otomatis (' + r.sumber + '). Pastikan rekeningnya benar.';
        }
    }
    async function antre() {
        tampil();
        if (sibuk) return;
        sibuk = true;
        for (;;) {
            var f = Array.from(input.files).find(function (x) { return !hasil.has(kunci(x)); });
            if (!f) break;
            var h;
            try {
                var fd = new FormData();
                fd.append('file', f);
                fd.append('jenis', @json($jenis));
                var res = await fetch(@json(route('nota.baca')), { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } });
                h = res.ok ? await res.json() : { terbaca: false, galat: res.status === 419 || res.status === 401 ? 'Sesi habis, muat ulang halaman' : 'Gagal dibaca', items: [], barang: [] };
            } catch (e) { h = { terbaca: false, galat: 'Gagal dibaca', items: [], barang: [] }; }
            hasil.set(kunci(f), h);
            tampil();
        }
        sibuk = false;
    }
    input.addEventListener('change', antre);
    if (input.files.length) antre();
    var form = input.form, tombol = document.getElementById('tombol-buat');
    form.addEventListener('submit', function () { tombol.disabled = true; tombol.textContent = 'Membaca nota & membuat draft…'; });
    window.addEventListener('pageshow', function (e) { if (e.persisted) { tombol.disabled = false; tombol.textContent = @json($teks['tombol']); } });
})();
</script>
@endpush
