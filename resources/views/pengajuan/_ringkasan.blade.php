@use('App\Support\Rupiah')
@use('App\Support\TanggalIndonesia')
<section class="card ringkasan">
    <h3>Hasil baca form</h3>
    <table class="kv">
        <tr><th>Digunakan untuk</th><td><strong>{{ $p->digunakan_untuk ?: '—' }}</strong></td></tr>
        <tr><th>Tanggal</th><td>{{ $p->tanggal ? TanggalIndonesia::denganHari($p->tanggal) : '—' }}
            <small class="muted">· diperlukan {{ $p->diperlukan_tanggal ? TanggalIndonesia::panjang($p->diperlukan_tanggal) : '—' }}</small></td></tr>
        <tr><th>Permintaan dari</th><td>{{ $p->permintaan_dari }}</td></tr>
        <tr><th>Sumber dana</th><td>{{ $p->sumber_dana }}</td></tr>
        <tr><th>Rekening</th><td>{{ $p->bank ?: '—' }} · {{ $p->rekening_nomor ?: '—' }} · a/n {{ $p->rekening_nama ?: '—' }}</td></tr>
    </table>
    @if($p->items->isNotEmpty())
    <div class="table-wrap">
    <table class="table compact">
        <thead><tr><th>Jenis</th><th>Spesifikasi</th><th class="num">Vol</th><th>Satuan</th><th class="num">Harga</th><th class="num">Jumlah</th></tr></thead>
        <tbody>
        @foreach($p->items as $it)
            <tr><td>{{ $it->jenis }}</td><td>{!! nl2br(e($it->spesifikasi)) !!}</td><td class="num">{{ $it->volumeText() }}</td><td>{{ $it->satuan }}</td>
                <td class="num">{{ Rupiah::format($it->harga) }}</td><td class="num">{{ Rupiah::format($it->jumlah) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr><th colspan="5" class="num">TOTAL</th><th class="num">{{ $p->totalRupiah() }}</th></tr></tfoot>
    </table>
    </div>
    @endif
</section>
