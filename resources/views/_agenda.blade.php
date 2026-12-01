{{-- Agenda rutin hari ini (config bendahara.rutin). Centang disimpan di browser per tanggal. --}}
@php
    $agenda = \App\Support\Rutin::hariIni(now());
    $segera = \App\Support\Rutin::segera(now(), 5);
    $items = array_merge(
        array_map(fn ($i) => $i + ['jenis' => 'Bulanan'], $agenda['bulanan']),
        array_map(fn ($i) => $i + ['jenis' => 'Pekanan'], $agenda['pekanan']),
    );
    $kunciHari = now()->format('Y-m-d');
@endphp
<section class="card agenda" data-agenda="{{ $kunciHari }}">
    <div class="agenda-utama">
        <div class="card-head">
            <h3>Agenda hari ini</h3>
            @if($items)<span class="small muted" data-agenda-hitung></span>@endif
        </div>
        @if($agenda['libur'] && ! $items)
            <p class="muted" style="margin: 0">Hari libur. Tidak ada agenda rutin.</p>
        @elseif(! $items)
            <p class="muted" style="margin: 0">Tidak ada agenda pekanan atau bulanan hari ini.</p>
        @else
            <ul class="agenda-list">
                @foreach($items as $i => $it)
                    <li>
                        <label>
                            <input type="checkbox" data-agenda-item="{{ md5($it['teks']) }}">
                            <span>{{ $it['teks'] }}</span>
                        </label>
                        @if($it['jenis'] === 'Bulanan')<span class="badge info">Bulanan</span>@endif
                        @if(! empty($it['rute']))<a class="small" href="{{ route($it['rute'][0], $it['rute'][1]) }}">Buka →</a>@endif
                    </li>
                @endforeach
            </ul>
        @endif
        @if($agenda['harian'])
            <p class="agenda-harian"><span>Harian:</span> {{ implode(' · ', $agenda['harian']) }}</p>
        @endif
    </div>
    <div class="agenda-segera">
        <h4>Segera</h4>
        @forelse($segera as $s)
            <div class="segera-item">
                <span class="tgl"><strong>{{ $s['tanggal']->format('j') }}</strong>{{ mb_substr(\App\Support\TanggalIndonesia::bulan((int) $s['tanggal']->format('n')), 0, 3) }}</span>
                <span>{{ $s['teks'] }}</span>
            </div>
        @empty
            <p class="muted small" style="margin: 0">Tidak ada agenda bulanan 5 hari ke depan.</p>
        @endforelse
    </div>
</section>
@push('scripts')
<script>
(function () {
    var box = document.querySelector('[data-agenda]');
    if (!box) return;
    var kunci = 'agenda-' + box.dataset.agenda, simpan = {};
    try { simpan = JSON.parse(localStorage.getItem(kunci) || '{}'); } catch (e) {}
    var cek = box.querySelectorAll('[data-agenda-item]'), hitung = box.querySelector('[data-agenda-hitung]');
    var segar = function () {
        var n = 0;
        cek.forEach(function (c) { if (c.checked) n++; c.closest('li').classList.toggle('beres', c.checked); });
        if (hitung) hitung.textContent = n + ' dari ' + cek.length + ' selesai';
    };
    cek.forEach(function (c) {
        c.checked = !!simpan[c.dataset.agendaItem];
        c.addEventListener('change', function () {
            simpan[c.dataset.agendaItem] = c.checked;
            try { localStorage.setItem(kunci, JSON.stringify(simpan)); } catch (e) {}
            segar();
        });
    });
    segar();
})();
</script>
@endpush
