/*
 * Input file bertahap.
 *
 * Bawaan browser: memilih file lagi pada <input type="file" multiple> MENGGANTI pilihan sebelumnya.
 * Skrip ini membuat setiap input file multiple menyimpan daftar sendiri, sehingga file bisa
 * ditambahkan sedikit demi sedikit (pilih atau seret), dan tiap file bisa dihapus dari daftar.
 *
 * Cara kerja: listener "change" fase capture di document berjalan SEBELUM listener halaman,
 * menggabungkan file baru dengan daftar tersimpan, lalu menulis ulang input.files lewat
 * DataTransfer. Listener halaman (teks "n file: …", tombol "Baca n form") melihat daftar gabungan.
 */
(function () {
    if (typeof DataTransfer === 'undefined') return;

    var daftar = new WeakMap();

    function kunci(f) { return f.name + '|' + f.size + '|' + f.lastModified; }

    function ukuran(b) {
        if (b < 1024) return b + ' B';
        if (b < 1024 * 1024) return Math.round(b / 1024) + ' KB';
        return (b / 1024 / 1024).toFixed(1).replace('.', ',') + ' MB';
    }

    function tulis(input, files) {
        var dt = new DataTransfer();
        files.forEach(function (f) { dt.items.add(f); });
        input.files = dt.files;
    }

    function wadah(input) {
        if (input._berkasList) return input._berkasList;
        var ul = document.createElement('ul');
        ul.className = 'berkas-list';
        ul.hidden = true;
        var label = input.closest('label');
        var acuan = label || input;
        acuan.parentNode.insertBefore(ul, acuan.nextSibling);
        input._berkasList = ul;
        return ul;
    }

    function render(input) {
        var files = daftar.get(input) || [];
        var ul = wadah(input);
        ul.innerHTML = '';
        ul.hidden = files.length === 0;
        files.forEach(function (f, i) {
            var li = document.createElement('li');
            var nama = document.createElement('span');
            nama.className = 'berkas-nama';
            nama.textContent = (i + 1) + '. ' + f.name;
            var info = document.createElement('small');
            info.className = 'muted';
            info.textContent = ukuran(f.size);
            var hapus = document.createElement('button');
            hapus.type = 'button';
            hapus.className = 'berkas-hapus';
            hapus.textContent = '\u00d7';
            hapus.title = 'Hapus ' + f.name;
            hapus.setAttribute('aria-label', 'Hapus ' + f.name);
            hapus.addEventListener('click', function () {
                var sisa = (daftar.get(input) || []).filter(function (g) { return g !== f; });
                daftar.set(input, sisa);
                tulis(input, sisa);
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
            li.appendChild(nama);
            li.appendChild(info);
            li.appendChild(hapus);
            ul.appendChild(li);
        });
        if (files.length) {
            var aksi = document.createElement('li');
            aksi.className = 'berkas-aksi';
            var tambah = document.createElement('button');
            tambah.type = 'button';
            tambah.className = 'btn soft';
            tambah.textContent = '+ Tambah file';
            tambah.addEventListener('click', function () { input.click(); });
            var kosong = document.createElement('button');
            kosong.type = 'button';
            kosong.className = 'btn soft';
            kosong.textContent = 'Hapus semua';
            kosong.addEventListener('click', function () {
                daftar.set(input, []);
                tulis(input, []);
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
            var jumlah = document.createElement('small');
            jumlah.className = 'muted';
            jumlah.textContent = files.length + ' file dipilih';
            aksi.appendChild(jumlah);
            aksi.appendChild(tambah);
            aksi.appendChild(kosong);
            ul.appendChild(aksi);
        }
    }

    document.addEventListener('change', function (ev) {
        var input = ev.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.multiple) return;
        var lama = daftar.get(input) || [];
        var ada = {};
        lama.forEach(function (f) { ada[kunci(f)] = true; });
        var gabung = lama.slice();
        Array.from(input.files).forEach(function (f) {
            if (!ada[kunci(f)]) { ada[kunci(f)] = true; gabung.push(f); }
        });
        daftar.set(input, gabung);
        if (gabung.length !== input.files.length) tulis(input, gabung);
        render(input);
    }, true);

    // Batal di jendela pilih file (atau memilih file yang sudah ada) tidak boleh mengosongkan daftar.
    document.addEventListener('cancel', function (ev) {
        var input = ev.target;
        if (input instanceof HTMLInputElement && input.type === 'file' && daftar.has(input)) tulis(input, daftar.get(input));
    }, true);

    // Setelah form dikirim lalu kembali (back), browser bisa mengosongkan input: samakan daftar.
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('input[type=file][multiple]').forEach(function (input) {
            if (daftar.has(input) && input.files.length === 0) { daftar.set(input, []); render(input); }
        });
    });
})();
