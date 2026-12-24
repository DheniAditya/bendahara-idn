/* Form pengajuan: rincian dinamis, total & terbilang, pemilih kode RKA. Tanpa build step. */
(function () {
    'use strict';
    const cfg = window.PENGAJUAN || {};
    const $ = (s, el = document) => el.querySelector(s);
    const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));

    // ---------- util
    const rupiah = (n) => (n < 0 ? '-' : '') + 'Rp' + Math.abs(Math.round(n)).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const parseRp = (s) => {
        s = String(s ?? '').trim().replace(/,\d{1,2}$/, '');
        const d = s.replace(/\D+/g, '');
        return d ? (/^[-(]/.test(s) ? -1 : 1) * parseInt(d, 10) : 0; // minus = diskon / potongan
    };
    const parseNum = (s) => {
        const v = parseFloat(String(s ?? '').replace(',', '.'));
        return isNaN(v) ? 0 : v;
    };
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const SAT = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
    function kata(n) {
        if (n < 12) return SAT[n];
        if (n < 20) return SAT[n - 10] + ' Belas';
        if (n < 100) return SAT[Math.floor(n / 10)] + ' Puluh ' + kata(n % 10);
        if (n < 200) return 'Seratus ' + kata(n - 100);
        if (n < 1000) return SAT[Math.floor(n / 100)] + ' Ratus ' + kata(n % 100);
        if (n < 2000) return 'Seribu ' + kata(n - 1000);
        if (n < 1e6) return kata(Math.floor(n / 1000)) + ' Ribu ' + kata(n % 1000);
        if (n < 1e9) return kata(Math.floor(n / 1e6)) + ' Juta ' + kata(n % 1e6);
        if (n < 1e12) return kata(Math.floor(n / 1e9)) + ' Miliar ' + kata(n % 1e9);
        return kata(Math.floor(n / 1e12)) + ' Triliun ' + kata(n % 1e12);
    }
    const terbilang = (n) => (n === 0 ? 'Nol' : kata(n).replace(/\s+/g, ' ').trim()) + ' Rupiah';

    // ---------- rincian
    const tbody = $('#items tbody');
    let total = 0;

    function rowHtml(i, it) {
        const harga = it.harga === '' || it.harga == null ? '' : rupiah(parseRp(it.harga)).replace('Rp', '');
        return `<tr>
            <td class="no">${i + 1}</td>
            <td><input name="items[${i}][jenis]" value="${esc(it.jenis)}" required></td>
            <td><textarea name="items[${i}][spesifikasi]" rows="1">${esc(it.spesifikasi)}</textarea></td>
            <td><input name="items[${i}][volume]" value="${esc(it.volume ?? 1)}" inputmode="decimal" class="vol"></td>
            <td><input name="items[${i}][satuan]" value="${esc(it.satuan)}" list="list-satuan"></td>
            <td><input name="items[${i}][harga]" value="${esc(harga)}" inputmode="numeric" class="harga" placeholder="0"></td>
            <td class="num jumlah">Rp0</td>
            <td><button type="button" class="icon del" title="Hapus baris">×</button></td>
        </tr>`;
    }

    function collect() {
        return $$('tr', tbody).map((tr) => ({
            jenis: $('[name$="[jenis]"]', tr).value,
            spesifikasi: $('[name$="[spesifikasi]"]', tr).value,
            volume: $('[name$="[volume]"]', tr).value,
            satuan: $('[name$="[satuan]"]', tr).value,
            harga: $('[name$="[harga]"]', tr).value,
        }));
    }

    function render(items) {
        tbody.innerHTML = items.map((it, i) => rowHtml(i, it)).join('');
        recalc();
    }

    function recalc() {
        total = 0;
        $$('tr', tbody).forEach((tr) => {
            const j = Math.round(parseNum($('.vol', tr).value) * parseRp($('.harga', tr).value));
            $('.jumlah', tr).textContent = rupiah(j);
            total += j;
        });
        $('#total').textContent = rupiah(total);
        $('#terbilang').textContent = total ? 'Terbilang: ' + terbilang(total) : '';
        updateRkaPreview();
    }

    if (tbody) {
        render(cfg.items && cfg.items.length ? cfg.items : [{ volume: 1 }]);
        tbody.addEventListener('input', recalc);
        tbody.addEventListener('focusout', (e) => {
            if (e.target.classList.contains('harga') && e.target.value.trim() !== '') {
                e.target.value = rupiah(parseRp(e.target.value)).replace('Rp', '');
            }
        });
        tbody.addEventListener('click', (e) => {
            if (!e.target.classList.contains('del')) return;
            const items = collect();
            if (items.length <= 1) return;
            items.splice($$('tr', tbody).indexOf(e.target.closest('tr')), 1);
            render(items);
        });
        $('#add-item').addEventListener('click', () => {
            const items = collect();
            items.push({ volume: 1 });
            render(items);
            $$('tr', tbody).pop().querySelector('input').focus();
        });
        const dl = document.createElement('datalist');
        dl.id = 'list-satuan';
        dl.innerHTML = ['pekan', 'bulan', 'paket', 'pcs', 'orang', 'siswa', 'kali', 'unit', 'set', 'kegiatan', 'pax'].map((s) => `<option>${s}</option>`).join('');
        document.body.appendChild(dl);
    }

    // ---------- tanggal: diperlukan = tanggal + 1 (selama belum diubah manual)
    const tgl = $('#tanggal');
    const perlu = $('#diperlukan');
    if (tgl && perlu) {
        let manual = false;
        perlu.addEventListener('input', () => (manual = true));
        tgl.addEventListener('change', () => {
            if (manual || !tgl.value) return;
            const d = new Date(tgl.value + 'T00:00:00');
            d.setDate(d.getDate() + 1);
            perlu.value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        });
    }

    // ---------- rekening tersimpan (Pengaturan › Rekening Tujuan)
    const isiRekening = (d) => Object.keys(d).forEach((k) => { const el = $(`[name="${k}"]`); if (el) el.value = d[k]; });
    $$('button[data-rek]').forEach((b) => b.addEventListener('click', () => isiRekening(JSON.parse(b.dataset.rek))));
    $$('select[data-rek-pilih]').forEach((s) => s.addEventListener('change', () => {
        const o = s.selectedOptions[0];
        if (o && o.dataset.rek) isiRekening(JSON.parse(o.dataset.rek));
    }));

    // ---------- RKA
    const box = $('#rka-box');
    if (!box) return;
    const sumberDana = $('#sumber_dana');
    const radios = $$('[name="rka_mode"]');
    const kodeInput = $('#rka_kode');
    const tabInput = $('#rka_tab');
    const rowInput = $('#rka_row');
    const results = $('#rka-results');
    const detail = $('#rka-detail');
    let current = null; // ringkasan kode terpilih

    function syncMode() {
        const titipan = sumberDana.value === 'Titipan';
        if (titipan) radios.find((r) => r.value === 'non_rka').checked = true;
        radios.forEach((r) => (r.disabled = titipan && r.value === 'rka'));
        $('#titipan-note').hidden = !titipan;
        box.hidden = radios.find((r) => r.checked).value !== 'rka';
    }
    sumberDana.addEventListener('change', syncMode);
    radios.forEach((r) => r.addEventListener('change', syncMode));
    syncMode();

    async function getJson(url) {
        const res = await fetch(url, { headers: { Accept: 'application/json' } });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.message || 'Gagal memuat data RKA (' + res.status + ').');
        return data;
    }

    function slotText(r) {
        // Semua slot terisi (I, II, III, ...); data lama tanpa "slots" tetap memakai slot I & II.
        const list = r.slots || [
            { slot: 'I', no: r.no1, nom: r.nom1 }, { slot: 'II', no: r.no2, nom: r.nom2 },
        ].filter((x) => x.no || x.nom);
        const s = list.map((x) => `${x.slot}: ${esc(x.no || '?')} ${rupiah(x.nom)}`);
        return s.length ? s.join(' · ') : 'slot kosong';
    }

    async function search() {
        const q = $('#rka-q').value.trim();
        if (q.length < 2) return;
        results.innerHTML = '<p class="muted">Mencari…</p>';
        try {
            const data = await getJson(cfg.rkaSearchUrl + '?' + new URLSearchParams({ q, tanggal: tgl.value }));
            if (!data.results.length) {
                results.innerHTML = `<p class="muted">Tidak ada yang cocok di tab ${esc((data.tabs || []).join(' / '))}. Coba kata lain, atau pilih Non RKA.</p>`;
                return;
            }
            results.innerHTML = data.results.map((r, i) => `
                <div class="rka-item">
                    <div>
                        <strong class="mono">${esc(r.kode)}</strong> <span class="badge">${esc(r.tab)}</span>
                        ${r.writable ? '' : '<span class="badge warn">tab tidak bisa ditulisi</span>'}
                        <div>${esc(r.nama)}</div>
                        <small class="muted">${r.rows.length} baris · Pagu ${rupiah(r.pagu)} · Terpakai ${rupiah(r.terpakai)}</small>
                    </div>
                    <button type="button" class="btn small" data-i="${i}">Pilih</button>
                </div>`).join('');
            $$('[data-i]', results).forEach((b) => b.addEventListener('click', () => {
                rowInput.value = '';
                choose(data.results[+b.dataset.i]);
                results.innerHTML = '';
            }));
        } catch (e) {
            results.innerHTML = `<p class="error">${esc(e.message)}</p>`;
        }
    }

    function choose(r) {
        current = r;
        kodeInput.value = r.kode;
        tabInput.value = r.tab;
        rowInput.value = ''; // nomor & anggaran per kode RKA, bukan per baris
        const adaIsi = (x) => (x.slots ? x.slots.length > 0 : (x.no1 || x.nom1 || x.no2 || x.nom2));
        const terisi = r.rows.filter(adaIsi);
        detail.innerHTML = `
            <p><strong class="mono">${esc(r.kode)}</strong> — ${esc(r.nama)} <span class="badge">${esc(r.tab)}</span></p>
            <div class="rka-kode-ringkas">
                <div><span>Pagu kode</span><strong>${rupiah(r.pagu)}</strong></div>
                <div><span>Terpakai</span><strong>${rupiah(r.terpakai)}</strong></div>
                <div><span>Sisa sebelum pengajuan ini</span><strong>${rupiah(r.pagu - r.terpakai)}</strong></div>
            </div>
            <details class="rka-rincian">
                <summary>Rincian ${r.rows.length} baris kode ini${terisi.length ? ` · ${terisi.length} baris sudah berisi pengajuan` : ''}</summary>
                <ul>${r.rows.map((x) => `<li>${esc(x.detail)} — ${rupiah(x.jumlah)}${adaIsi(x) ? ` <small class="muted">(${slotText(x)})</small>` : ''}</li>`).join('')}</ul>
            </details>
            <p class="rka-preview" id="rka-preview"></p>
            <p class="muted small">Nomor pengajuan ditulis otomatis di slot kosong pertama kode ini; Sisa dihitung dari pagu seluruh baris kode.</p>`;
        updateRkaPreview();
    }

    function updateRkaPreview() {
        const el = $('#rka-preview');
        if (!el || !current) return;
        // Patokan kode RKA: semua baris kode dijumlahkan.
        const pagu = current.pagu;
        const terpakai = current.terpakai;
        const sisa = pagu - terpakai - total;
        el.className = 'rka-preview ' + (sisa < 0 ? 'bad' : 'good');
        el.innerHTML = `Pagu ${rupiah(pagu)} − Terpakai ${rupiah(terpakai)} − Pengajuan ${rupiah(total)} = <strong>${rupiah(sisa)}</strong> → ${sisa < 0 ? 'Melebihi RKA' : 'Sesuai RKA'}`;
    }

    async function checkKode(silent) {
        const kode = kodeInput.value.trim();
        if (!kode) return;
        if (!silent) detail.innerHTML = '<p class="muted">Memuat…</p>';
        try {
            const data = await getJson(cfg.rkaKodeUrl + '?' + new URLSearchParams({ kode, tanggal: tgl.value, tab: tabInput.value }));
            choose(data.result);
        } catch (e) {
            current = null;
            tabInput.value = '';
            detail.innerHTML = `<p class="error">${esc(e.message)}</p>`;
        }
    }

    $('#rka-search').addEventListener('click', search);
    $('#rka-q').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); search(); } });
    $('#rka-check').addEventListener('click', () => { rowInput.value = ''; checkKode(false); });
    kodeInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); rowInput.value = ''; checkKode(false); } });
    if (kodeInput.value.trim() && !box.hidden) checkKode(true);
})();
