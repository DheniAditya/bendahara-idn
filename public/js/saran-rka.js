// Saran kode RKA otomatis per baris: elemen [data-saran-baris] dengan data-cari (kata kunci),
// data-tanggal, data-total; di dalamnya [data-saran] (tempat chip), [data-kode] (isian kode), [data-mode] (opsional).
(function () {
    var url = document.querySelector('meta[name="rka-search"]');
    url = url ? url.content : null;
    if (!url) return;
    var rp = function (n) { return 'Rp' + Number(n || 0).toLocaleString('id-ID'); };

    document.querySelectorAll('[data-saran-baris]').forEach(function (row) {
        var box = row.querySelector('[data-saran]'), kode = row.querySelector('[data-kode]'), mode = row.querySelector('[data-mode]');
        if (!box || !kode) return;
        if (mode) {
            var aturMode = function () { var non = mode.value === 'non_rka'; kode.disabled = non; box.hidden = non; };
            mode.addEventListener('change', aturMode); aturMode();
        }
        var q = row.dataset.cari;
        if (!q) { box.innerHTML = ''; return; }
        box.innerHTML = '<span class="muted small">Mencari saran RKA…</span>';
        fetch(url + '?q=' + encodeURIComponent(q) + '&tanggal=' + (row.dataset.tanggal || ''), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var hasil = (d.results || []).slice(0, 4);
                box.innerHTML = '';
                if (!hasil.length) { box.innerHTML = '<span class="muted small">Tidak ada saran; ketik kode manual.</span>'; return; }
                hasil.forEach(function (r) {
                    var sisa = r.pagu - r.terpakai, kurang = sisa < Number(row.dataset.total || 0);
                    var b = document.createElement('button');
                    b.type = 'button'; b.className = 'chip' + (kurang ? ' kurang' : '');
                    b.textContent = r.kode.replace(/^RKA\/IDN-SLO\/\d+\//, '') + ' · ' + r.nama + ' · sisa ' + rp(sisa) + ' (' + r.tab + ')';
                    b.title = r.kode + (kurang ? ' — sisa tidak cukup' : '');
                    b.addEventListener('click', function () {
                        kode.value = r.kode;
                        box.querySelectorAll('.chip').forEach(function (c) { c.classList.remove('dipilih'); });
                        b.classList.add('dipilih');
                    });
                    if (kode.value && kode.value.toUpperCase() === r.kode.toUpperCase()) b.classList.add('dipilih');
                    box.appendChild(b);
                });
            })
            .catch(function () { box.innerHTML = '<span class="muted small">Saran RKA tidak tersedia; ketik kode manual.</span>'; });
    });
})();
