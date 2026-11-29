        <section class="card" id="rka-section">
            <h3>Kesesuaian anggaran RKA</h3>
            <div class="seg">
                <label><input type="radio" name="rka_mode" value="rka" @checked(old('rka_mode', $p->rka_mode) !== 'non_rka')> Pakai RKA</label>
                <label><input type="radio" name="rka_mode" value="non_rka" @checked(old('rka_mode', $p->rka_mode) === 'non_rka')> Non RKA</label>
                <span class="muted" id="titipan-note" hidden>Sumber Titipan selalu Non RKA.</span>
            </div>

            <div id="rka-box">
                <input type="hidden" name="rka_tab" id="rka_tab" value="{{ old('rka_tab', $p->rka_tab) }}">
                <input type="hidden" name="rka_row" id="rka_row" value="{{ old('rka_row', $p->rka_row) }}">
                <div class="grid-2">
                    <label class="field"><span>Cari di RKA (bulan ini &amp; bulan lalu)</span>
                        <span class="input-btn">
                            <input id="rka-q" placeholder="kata kunci, mis. biaya makan pekan 3">
                            <button type="button" class="btn small" id="rka-search">Cari</button>
                        </span></label>
                    <label class="field"><span>Kode anggaran RKA</span>
                        <span class="input-btn">
                            <input name="rka_kode" id="rka_kode" value="{{ old('rka_kode', $p->rka_kode) }}" placeholder="RKA/IDN-SLO/2026/XI/041">
                            <button type="button" class="btn small" id="rka-check">Cek</button>
                        </span></label>
                </div>
                <div id="rka-results" class="rka-results"></div>
                <div id="rka-detail" class="rka-detail"></div>
            </div>
        </section>
