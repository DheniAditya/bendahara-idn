        <section class="card">
            <h3>Data pengajuan</h3>
            <div class="grid-4">
                <label class="field"><span>Tanggal permintaan</span>
                    <input type="date" name="tanggal" value="{{ old('tanggal', $tgl($p->tanggal)) }}" required id="tanggal"></label>
                <label class="field"><span>Diperlukan tanggal</span>
                    <input type="date" name="diperlukan_tanggal" value="{{ old('diperlukan_tanggal', $tgl($p->diperlukan_tanggal)) }}" required id="diperlukan"></label>
                <label class="field"><span>Permintaan dari</span>
                    <input name="permintaan_dari" value="{{ old('permintaan_dari', $p->permintaan_dari) }}" required list="list-unit"></label>
                <label class="field"><span>Sumber dana</span>
                    <select name="sumber_dana" id="sumber_dana">
                        @foreach(config('bendahara.sumber_dana') as $s)
                            <option @selected(old('sumber_dana', $p->sumber_dana) === $s)>{{ $s }}</option>
                        @endforeach
                    </select></label>
            </div>
            <datalist id="list-unit"><option>SMP SMK</option><option>SMP</option><option>SMK</option><option>ASRAMA</option></datalist>
            <label class="field"><span>Digunakan untuk (perihal)</span>
                <input name="digunakan_untuk" value="{{ old('digunakan_untuk', $p->digunakan_untuk) }}" required maxlength="200"
                       placeholder="mis. Biaya Makan 16 - 22 November 2026" id="digunakan_untuk"></label>
            <label class="field"><span>Alasan kebutuhan <small class="muted">(kosongkan = "Anggaran Untuk &lt;perihal&gt;")</small></span>
                <input name="alasan_kebutuhan" value="{{ old('alasan_kebutuhan', $p->alasan_kebutuhan) }}" maxlength="500"></label>
        </section>

        <section class="card">
            <div class="card-head">
                <h3>Rincian</h3>
                <button type="button" class="btn small" id="add-item">+ Baris</button>
            </div>
            <div class="table-wrap">
            <table class="table items" id="items">
                <thead><tr>
                    <th style="width:2.5rem">No</th><th>Jenis barang</th><th>Spesifikasi</th>
                    <th style="width:6rem">Volume</th><th style="width:7rem">Satuan</th>
                    <th style="width:10rem">Harga</th><th class="num" style="width:9rem">Jumlah</th><th style="width:2rem"></th>
                </tr></thead>
                <tbody></tbody>
                <tfoot><tr>
                    <th colspan="6" class="num">TOTAL</th><th class="num" id="total">Rp0</th><th></th>
                </tr></tfoot>
            </table>
            </div>
            <p class="muted terbilang" id="terbilang"></p>
        </section>

        <section class="card">
            <h3>Rekening tujuan</h3>
            <div class="grid-3">
                <label class="field"><span>Bank</span>
                    <input name="bank" value="{{ old('bank', $p->bank) }}" required placeholder="BSI / BCA / ..."></label>
                <label class="field"><span>Nomor rekening</span>
                    <input name="rekening_nomor" value="{{ old('rekening_nomor', $p->rekening_nomor) }}" required placeholder="(014) 5726259221"></label>
                <label class="field"><span>Atas nama</span>
                    <input name="rekening_nama" value="{{ old('rekening_nama', $p->rekening_nama) }}" required></label>
            </div>
            <div class="rek-pilih">
                @if(($rekeningTujuan ?? collect())->isNotEmpty())
                <label class="sr-only" for="rek-pilih">Pilih dari daftar rekening</label>
                <select id="rek-pilih" data-rek-pilih>
                    <option value="">Isi dari daftar rekening tersimpan…</option>
                    @foreach($rekeningTujuan as $r)
                        <option value="{{ $r->id }}" data-rek='@json($r->untukForm())'>{{ $r->label() }} — {{ $r->nomor }}</option>
                    @endforeach
                </select>
                @endif
                <a class="small" href="{{ route('pengaturan.rekening') }}" target="_blank">Kelola daftar rekening ↗</a>
            </div>
        </section>
