{{-- Tahap setelah surat: Cair → Ditransfer → LPJ masuk → Selesai --}}
@php
    $tahap = \App\Models\Pengajuan::TAHAP;
    $terakhir = $p->tahapTerakhir();
    $kunci = array_keys($tahap);
    $berikut = $p->selesai_at ? null : ($terakhir === null ? 'cair' : ($kunci[array_search($terakhir, $kunci, true) + 1] ?? null));
@endphp
<section class="card tahap-card">
    <div class="card-head">
        <div>
            <h3>Tahap setelah surat</h3>
            <p class="muted small" style="margin: 4px 0 0">
                @if($nomorSurat = ($antrean->terpakai()[$p->nomor] ?? null))
                    Masuk surat {{ \App\Support\TanggalIndonesia::panjang($nomorSurat->tanggal) }} ·
                    <a href="{{ route('surat.show', $nomorSurat) }}">lihat surat</a>
                @else
                    Belum masuk surat pencairan.
                @endif
            </p>
        </div>
        <div class="actions">
            @if($berikut)
                <form method="post" action="{{ route('pengajuan.tahap', $p) }}">
                    @csrf <input type="hidden" name="tahap" value="{{ $berikut }}">
                    <button class="btn primary small">Tandai: {{ $tahap[$berikut][1] }}</button>
                </form>
            @endif
            @if(! $p->selesai_at && $berikut !== 'selesai')
                <form method="post" action="{{ route('pengajuan.tahap', $p) }}" title="Untuk pengajuan yang tidak perlu LPJ">
                    @csrf <input type="hidden" name="tahap" value="selesai">
                    <button class="btn small">Selesai tanpa LPJ</button>
                </form>
            @endif
        </div>
    </div>
    <ol class="stepper tahap">
        @foreach($tahap as $key => [$kolom, $tombol, $label])
            <li @class(['done' => $p->{$kolom}, 'active' => $key === $berikut])>
                <span class="num-dot">{{ $loop->iteration }}</span>
                <span class="lbl">{{ $label }}
                    @if($p->{$kolom})<small>{{ $p->{$kolom}->format('d/m/Y') }}</small>@endif
                </span>
            </li>
        @endforeach
    </ol>
    @if($terakhir)
        <form method="post" action="{{ route('pengajuan.tahap', $p) }}" style="margin: 12px 0 0">
            @csrf <input type="hidden" name="tahap" value="{{ $terakhir }}"><input type="hidden" name="batal" value="1">
            <button class="link small">Batalkan tanda "{{ $tahap[$terakhir][2] }}"</button>
        </form>
    @endif
</section>
