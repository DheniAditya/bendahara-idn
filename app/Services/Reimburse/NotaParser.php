<?php

namespace App\Services\Reimburse;

use App\Support\RekeningSheet;

/**
 * Mengubah teks nota (dari PDF atau OCR) menjadi isian pengajuan. Hasilnya tebakan terbaik yang
 * dirapikan pengguna, jadi sebisa mungkin selalu ada isinya. Yang dikenali khusus:
 * - LPJ buatan LPJ Maker (tabel Debit / Kredit);
 * - nota pesanan Shopee;
 * - selain itu (faktur, struk, nota tulisan tangan): dibaca umum per baris.
 *
 * @phpstan-type Item array{jenis:string, spesifikasi:string, volume:int|float, satuan:string, harga:int, biaya?:bool}
 */
class NotaParser
{
    private const SATUAN = ['pcs', 'pc', 'buah', 'bh', 'unit', 'box', 'dus', 'pack', 'pak', 'pax', 'rim', 'botol', 'lembar', 'lbr',
        'kg', 'gr', 'liter', 'ltr', 'meter', 'mtr', 'm', 'm2', 'set', 'paket', 'orang', 'hari', 'jam', 'bulan', 'lusin', 'roll', 'sak', 'bungkus', 'bks', 'renteng', 'porsi'];

    /**
     * @param  string[]  $halaman  teks per halaman
     * @return array{jenis:string, perihal:string, vendor:string, atas_nama:string, items:array<int,array>, total:int, catatan:string[]}
     */
    public static function urai(array $halaman): array
    {
        $halaman = array_values(array_filter(array_map([self::class, 'bersih'], $halaman), fn ($t) => trim($t) !== ''));
        $semua = implode("\n", $halaman);
        if (self::adalahLpj($semua)) {
            return self::lpj($semua);
        }

        // Satu file bisa berisi beberapa nota (satu per halaman). Halaman tanpa total disambung ke berikutnya.
        $hasil = [];
        $sisa = '';
        foreach ($halaman as $t) {
            foreach (self::pisahShopee($t) as $bagian) {
                $t = ltrim($sisa."\n".$bagian);
                $r = self::adalahShopee($t) ? self::shopee($t) : self::umum($t);
                if ($r['total'] === 0) {
                    $sisa = $t;

                    continue;
                }
                $sisa = '';
                $hasil[] = $r;
            }
        }
        if (! $hasil) {
            return $sisa !== '' ? self::umum($sisa) : self::kosong();
        }

        $r = $hasil[0];
        foreach (array_slice($hasil, 1) as $x) {
            $r['items'] = array_merge($r['items'], $x['items']);
            $r['total'] += $x['total'];
            $r['catatan'] = array_merge($r['catatan'], $x['catatan']);
            $r['vendor'] = $r['vendor'] ?: $x['vendor'];
            $r['rekening'] ??= $x['rekening'];
        }
        if (count($hasil) > 1) {
            $r['perihal'] = self::perihalDariItem($r['items']);
        }

        return $r;
    }

    public static function adalahLpj(string $t): bool
    {
        return (bool) preg_match('/PERTANGGUNG\s?JAWABAN\s+ANGGARAN/i', $t) && preg_match('/debit/i', $t) && preg_match('/kredit/i', $t);
    }

    private static function adalahShopee(string $t): bool
    {
        return (bool) preg_match('/Nama Penjual|Shopee International/i', $t) && preg_match('/Rincian Pesanan/i', $t);
    }

    private static function kosong(): array
    {
        return ['jenis' => 'umum', 'perihal' => '', 'vendor' => '', 'atas_nama' => '', 'rekening' => null, 'items' => [], 'total' => 0, 'catatan' => []];
    }

    private static function bersih(string $t): string
    {
        $t = str_replace(["\r\n", "\r", "\u{FEFF}"], ["\n", "\n", ''], $t);
        $t = preg_replace('/[ \t\x{00A0}]+/u', ' ', $t) ?? $t;

        return preg_replace('/ *\n */', "\n", $t);
    }

    private static function datar(string $t): string
    {
        return trim(preg_replace('/\s+/u', ' ', $t));
    }

    // ------------------------------------------------------------------ LPJ (LPJ Maker)

    private static function lpj(string $t): array
    {
        $r = ['jenis' => 'lpj'] + self::kosong();
        if (preg_match('/PERTANGGUNG\s?JAWABAN\s+ANGGARAN\s*\n+([^\n]+)/i', $t, $m)) {
            $r['perihal'] = self::datar(str_replace(' - ', ' ', $m[1]));
        }
        if (preg_match('/Hormat\s+kami,?\s*\n+([^\n\d]{3,60})\n/i', $t."\n", $m)) {
            $r['atas_nama'] = self::datar($m[1]);
        }

        $t = preg_split('/Lampiran\s+Bukti\s+Transaksi/i', $t)[0];
        if (! preg_match('/Debit(?:\s*\(Rp\))?\s*Kredit(?:\s*\(Rp\))?(\s*Saldo\b)?(.*)$/is', $t, $m)) {
            return $r;
        }
        $adaSaldo = trim($m[1]) !== '';
        $isi = self::datar(preg_split('/\bTotal\s+(?:Debit|Kredit|Mutasi|Rp|\d)|Saldo\s+Akhir/i', $m[2])[0]);

        $uang = '(?:-?Rp\.?\s?)?-?\d[\d.]*|[-—–]';
        $pola = '~(?:^|\s)(?:\d{1,2}/\d{1,2}/\d{4}|\d{1,3})\s*(\D.*?)\s+(?:Tidak\s+terlampir|Terlampir(?:\s*\(\d+\))?|Tidak\s+ada)\s+('.$uang.')\s+('.$uang.')'
            .($adaSaldo ? '(?:\s+(?:'.$uang.'))' : '').'(?=\s|$)~iu';
        preg_match_all($pola, $isi, $baris, PREG_SET_ORDER);
        $debit = 0;
        foreach ($baris as $b) {
            $debit += NotaReader::angka($b[2]);
            $kredit = NotaReader::angka($b[3]);
            if ($kredit > 0) {
                $nama = self::kapital(self::datar($b[1]));
                $r['items'][] = self::item(self::singkat($nama, 60), $nama === self::singkat($nama, 60) ? '' : $nama, 1, 'paket', $kredit);
            }
        }
        $kredit = array_sum(array_column($r['items'], 'harga'));
        if ($debit > 0 && $kredit > $debit) {
            $r['items'][] = self::item('Dikurangi dana awal', 'Dana yang sudah diterima (debit di LPJ)', 1, 'paket', -$debit, true);
            $r['total'] = $kredit - $debit;
        } else {
            $r['total'] = $kredit;
            if ($debit > 0) {
                $r['catatan'][] = 'LPJ ini tidak kurang dana (dana masuk '.self::rp($debit).', pengeluaran '.self::rp($kredit).'). Pastikan memang perlu diajukan.';
            }
        }

        return $r;
    }

    // ------------------------------------------------------------------ Shopee

    /** Pisahkan beberapa nota Shopee yang teksnya menyatu dalam satu blok. */
    private static function pisahShopee(string $t): array
    {
        if (preg_match_all('/Total Pembayaran/i', $t) < 2 || ! preg_match('/End of receipt/i', $t)) {
            return [$t];
        }

        return array_values(array_filter(preg_split('/End of receipt/i', $t), fn ($b) => trim($b) !== ''));
    }

    private static function shopee(string $t): array
    {
        $r = ['jenis' => 'shopee'] + self::kosong();
        if (preg_match('/Nama Penjual\s*:\s*([^\n]+)/i', $t, $m)) {
            $r['vendor'] = self::datar($m[1]);
        }
        if (preg_match('/Total Pembayaran\s*:?\s*Rp\s?([\d.]+)/i', $t, $m)) {
            $r['total'] = NotaReader::angka($m[1]);
        }

        // Tabel produk: "1 <nama> <variasi> Rp<harga> <qty> Rp<subtotal>"
        if (preg_match('/Rincian Pesanan(.*?Kuantitas\s*Subtotal)(.*)$/is', $t, $m)) {
            $isi = preg_split('/\n(?:Subtotal\b|Total Kuantitas|Nota Pesanan|PT Shopee|Catatan Pembeli)/i', "\n".$m[2])[0];
            $isi = self::sambungBaris($isi);
            preg_match_all('/(.*?)\s*\bRp\s?([\d.]+)\s+(\d{1,4})\s+Rp\s?([\d.]+)/su', $isi, $baris, PREG_SET_ORDER);
            foreach ($baris as $b) {
                $nama = trim(preg_replace('/^\d{1,2}\s+(?=\S)/', '', self::datar($b[1])));
                $r['items'][] = self::item(self::namaPendek($nama), self::singkat($nama, 120), (int) $b[3], 'pcs', NotaReader::angka($b[2]));
            }
        }
        foreach ([
            'Ongkos Kirim' => 'Subtotal Pengiriman|Ongkos Kirim', 'Biaya Layanan' => 'Biaya Layanan', 'Biaya Penanganan' => 'Biaya Penanganan',
            'Diskon Ongkir' => 'Diskon Pengiriman|Subtotal Diskon Pengiriman', 'Diskon Voucher' => 'Diskon Voucher[^\n\d-]*|Voucher[^\n\d-]*',
        ] as $nama => $pola) {
            preg_match_all('/(?:^|\n)(?:'.$pola.')\s*:?\s*(-?)\s?Rp\s?([\d.]+)/i', $t, $m, PREG_SET_ORDER);
            $jumlah = array_sum(array_map(fn ($x) => NotaReader::angka($x[2]), $m));
            if ($jumlah > 0) {
                $r['items'][] = self::item($nama, $nama.' Shopee', 1, 'transaksi', str_starts_with($nama, 'Diskon') ? -$jumlah : $jumlah, true);
            }
        }
        $r['perihal'] = self::perihalDariItem($r['items']);

        return self::cocokkan($r);
    }

    /** Nama produk dipotong per ±45 huruf di tengah kata oleh Shopee: sambung tanpa spasi. */
    private static function sambungBaris(string $t): string
    {
        $hasil = '';
        $lama = '';
        foreach (explode("\n", $t) as $b) {
            $b = trim($b);
            if ($b === '') {
                continue;
            }
            $tengahKata = mb_strlen($lama) >= 38 && preg_match('/[\p{L}\d]$/u', $lama) && preg_match('/^[\p{Ll}\d]/u', $b);
            $hasil .= ($hasil === '' || $tengahKata ? '' : ' ').$b;
            $lama = $b;
        }

        return $hasil;
    }

    // ------------------------------------------------------------------ nota umum / OCR

    private static function umum(string $t): array
    {
        $r = self::kosong();
        $r['vendor'] = self::vendor($t);
        $r['rekening'] = self::rekening($t);
        $r['items'] = self::barisUmum($t);
        $jumlah = self::jumlah($r['items']);
        $r['total'] = self::totalUmum($t, $jumlah);
        if ($r['total'] === 0) {
            $r['total'] = $jumlah;
        }
        $r['items'] = self::pilihTafsir($r['items'], $r['total']);
        $jumlah = self::jumlah($r['items']);
        // Hasil baca item yang jauh dari total lebih menyesatkan daripada membantu.
        if ($r['total'] > 0 && $r['items'] && ($jumlah > $r['total'] * 2 || $jumlah < $r['total'] * 0.3)) {
            $r['catatan'][] = 'rincian barang tidak cocok dengan total, jadi dibuat satu baris saja';
            $r['items'] = [self::item($r['items'][0]['jenis'], '', 1, 'paket', $r['total'])];
        }
        $r['perihal'] = self::perihalDariItem($r['items']);

        return self::cocokkan($r);
    }

    private static function barisUmum(string $t): array
    {
        $items = [];
        $kini = null;
        $simpan = function () use (&$items, &$kini) {
            if ($kini && $kini['uang'] && ($i = self::susun($kini))) {
                $items[] = $i;
            }
            $kini = null;
        };
        foreach (explode("\n", $t) as $b) {
            $b = trim($b, " \t|*_-");
            if ($b === '') {
                continue;
            }
            $uang = self::uang($b);
            if (preg_match('/^(?:sub\s?-?total|grand\s?total|total|jumlah\s*(?:rp|:|total|bayar))/i', $b)) {
                $simpan();
                if ($items) {
                    break;
                }

                continue;
            }
            // Baris judul tabel, alamat, tanggal, dan kontak bukan barang.
            if (preg_match('/^(?:no\.?|qty|unit|harga|satuan|jumlah|banyaknya|uraian|keterangan|nama (?:barang|produk)|disk\.?\s?%?|diskon|deskripsi|description|item|price|amount)\b[\s\p{L}.%()\/]*$/iu', $b)
                || preg_match('/\b(?:telp|tlp|hp|wa|fax|npwp|alamat|jln?|jalan|kec|kab|rt|rw|tanggal|tgl|kepada|yth|no\.? ?(?:faktur|nota|ref|rek\w*|invoice)|invoice|faktur|jatuh tempo|metode|kasir|tunai|cash|kembali(?:an)?|bayar|debit|qris|terima kasih|hormat|penerima|bank|bca|bsi|bri|bni|mandiri|a\/?n)\b/i', $b)
                || preg_match('~\b\d{1,2}[/\-]\d{1,2}[/\-]\d{2,4}\b~', $b)) {
                continue;
            }
            if (! $uang && preg_match_all('/(?:qty|unit|harga|jumlah|disk|satuan|uraian|keterangan|banyaknya)/i', $b) >= 2) {
                continue; // judul tabel yang terbaca berantakan
            }
            $sisa = $b;
            foreach ($uang as $u) {
                $sisa = self::hapusSekali($sisa, $u['teks']);
            }
            $awal = null;
            if (preg_match('/^(\d{1,4})[.)]?\s+(?=\S)/', $sisa, $m)) {
                $awal = (int) $m[1];
                $sisa = substr($sisa, strlen($m[0]));
            }
            $satuan = '';
            $qty = null;
            $pola = '/(?:^|\s)(\d{1,4}(?:[.,]\d{1,2})?)?\s*(?:('.implode('|', self::SATUAN).')\b\.?)?\s*[x×@=]?\s*(?:rp\.?)?\s*$/iu';
            if (preg_match($pola, $sisa, $m) && (($m[1] ?? '') !== '' || ($m[2] ?? '') !== '')) {
                $qty = ($m[1] ?? '') !== '' ? (float) str_replace(',', '.', $m[1]) : null;
                $satuan = strtolower($m[2] ?? '');
                $sisa = substr($sisa, 0, strlen($sisa) - strlen($m[0]));
            }
            $nama = trim(preg_replace('/\s+/', ' ', $sisa), " .,:;|=x×@");
            $adaNama = self::miripNama($nama);

            if ($adaNama) {
                $simpan();
                $kini = ['nama' => $nama, 'uang' => [], 'bulat' => [], 'qty' => null, 'satuan' => ''];
            }
            if (! $kini) {
                continue;
            }
            $kini['uang'] = array_merge($kini['uang'], array_column($uang, 'nilai'));
            $kini['qty'] ??= $qty;
            $kini['satuan'] = $kini['satuan'] ?: $satuan;
            if ($awal !== null) {
                $kini['bulat'][] = $awal;
            }
        }
        $simpan();

        return array_slice($items, 0, 40);
    }

    /** Bukan coretan OCR: ada kata yang wajar dan sebagian besar potongannya berhuruf. */
    private static function miripNama(string $s): bool
    {
        $kata = preg_split('/\s+/', $s, -1, PREG_SPLIT_NO_EMPTY);
        $berhuruf = count(array_filter($kata, fn ($k) => preg_match('/\p{Latin}/u', $k)));

        return $kata && preg_match('/\p{Latin}{3}/u', $s) && $berhuruf >= 0.6 * count($kata);
    }

    /** Nama + angka-angka di sekitarnya → satu baris rincian. */
    private static function susun(array $k): ?array
    {
        $uang = array_values(array_filter($k['uang'], fn ($n) => $n >= 100));
        if (! $uang) {
            return null;
        }
        $nama = self::kapital($k['nama']);
        $biaya = (bool) preg_match('/\b(?:ongkir|ongkos|biaya|admin|ppn|pajak|packing)\b/i', $nama);
        $qty = 1;
        $harga = $uang[0];
        $alt = null;
        $tiga = count($uang) >= 3 ? self::tigaAngka($uang) : null;
        if ($tiga) {
            [$qty, $harga] = $tiga;
        } elseif (count($uang) >= 2) {
            // harga satuan × qty = jumlah
            $jumlah = max($uang);
            $harga = min($uang);
            $rasio = $harga > 0 ? $jumlah / $harga : 0;
            $terdekat = $k['qty'] && abs($rasio - $k['qty']) <= 0.02 * $k['qty'] ? $k['qty'] : round($rasio);
            if ($terdekat >= 1 && abs($rasio - $terdekat) <= 0.01 * $terdekat) {
                $qty = $terdekat;
            } else {
                $harga = $jumlah;
            }
        } elseif ($k['qty'] && $k['qty'] > 1) {
            // Hanya satu angka uang: anggap itu jumlah baris bila habis dibagi, supaya total tidak membengkak.
            if (fmod($harga, $k['qty']) == 0.0) {
                $alt = $harga; // kemungkinan lain: angka itu harga satuan (lihat pilihTafsir)
                $qty = $k['qty'];
                $harga = (int) ($harga / $k['qty']);
            }
        } elseif (count($k['bulat']) === 1 && $k['bulat'][0] > 1 && $k['bulat'][0] <= 100 && ! $k['qty'] && $k['satuan'] !== '') {
            $qty = $k['bulat'][0];
        }

        return self::item(self::singkat($nama, 60), mb_strlen($nama) > 60 ? $nama : '', $qty == (int) $qty ? (int) $qty : $qty, $k['satuan'] ?: ($biaya ? 'paket' : 'pcs'), (int) $harga, $biaya)
            + ($alt ? ['alt' => $alt] : []);
    }

    /** qty × harga = jumlah, untuk qty yang ikut terbaca seperti uang ("2.105 kg  10.000  21.050.000"). */
    private static function tigaAngka(array $uang): ?array
    {
        for ($i = 0; $i + 2 < count($uang); $i++) {
            if ($uang[$i] * $uang[$i + 1] === $uang[$i + 2]) {
                return [$uang[$i], $uang[$i + 1]];
            }
        }

        return null;
    }

    /** Baris dengan satu angka uang bisa berarti harga satuan atau jumlah: pilih yang mendekatkan ke total nota. */
    private static function pilihTafsir(array $items, int $total): array
    {
        foreach ($items as $n => $i) {
            if ($total > 0 && isset($i['alt'])) {
                $coba = $items;
                $coba[$n]['harga'] = $i['alt'];
                if (abs($total - self::jumlah($coba)) < abs($total - self::jumlah($items))) {
                    $items = $coba;
                }
            }
            unset($items[$n]['alt']);
        }

        return $items;
    }

    /** @return array<int, array{teks:string, nilai:int}> */
    private static function uang(string $b): array
    {
        preg_match_all('/(?<![\d.,\/\-])(?:(?:rp|idr)\.?\s?)?(?:\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{2})?|\d\.\d{6}|\d{4,8}|\d{1,3}\.\d{2})(?![\d\/])/i', $b, $m);
        $hasil = [];
        foreach ($m[0] as $x) {
            $angka = preg_replace('/^(?:rp|idr)\.?\s?/i', '', $x);
            $berRp = $angka !== $x;
            if (! $berRp && preg_match('/^\d{4,8}$/', $angka) && ($angka % 100 !== 0 || $angka < 1000 || preg_match('/^20[12]\d$/', $angka))) {
                continue; // kode pos, tahun, kode barang
            }
            // Tulisan tangan "225.000" sering terbaca "225.00".
            $nilai = preg_match('/^\d{1,3}\.\d{2}$/', $angka) ? (int) str_replace('.', '', $angka) * 10 : NotaReader::angka($angka);
            $hasil[] = ['teks' => $x, 'nilai' => $nilai];
        }

        return $hasil;
    }

    private static function totalUmum(string $t, int $jumlahItem): int
    {
        $semua = array_column(self::uang(str_replace("\n", ' ; ', $t)), 'nilai');
        $terbesar = $semua ? max($semua) : 0;
        // Jumlah baris persis muncul di nota: hampir pasti itu totalnya.
        if ($jumlahItem > 0 && count(array_keys($semua, $jumlahItem, true)) >= 1 && $jumlahItem === $terbesar) {
            return $jumlahItem;
        }
        $n = NotaReader::cariTotal($t)['total'] ?? 0;
        if ($n > 0 && $n < 1000 && $terbesar >= 1000) {
            $n *= 1000; // "Jumlah Rp 290" pada nota tulisan tangan
        }
        if ($n > 0) {
            return $n;
        }
        // Kata "total" ada tetapi angkanya terpisah (kolom OCR): pakai angka terbesar setelahnya.
        if (preg_match('/.*\b(?:total|jumlah)\b(.*)$/isu', $t, $m)) {
            $sesudah = array_column(self::uang(str_replace("\n", ' ; ', $m[1])), 'nilai');
            if ($sesudah && max($sesudah) >= 100) {
                return max($sesudah);
            }
        }

        return $jumlahItem > 0 ? 0 : $terbesar;
    }

    private static function vendor(string $t): string
    {
        if (preg_match('/\b((?:PT|CV|UD|Toko|TB)\.?\s+[A-Z][\w&.\' ]{2,40})/u', $t, $m)) {
            return self::datar($m[1]);
        }

        return '';
    }

    /** Rekening pembayaran yang tercetak di nota, mis. "Transfer BSI 720… a.n Nama" (boleh terpisah beberapa baris). */
    private static function rekening(string $t): ?array
    {
        $baris = array_values(array_filter(array_map('trim', explode("\n", $t)), fn ($b) => $b !== ''));
        foreach ($baris as $i => $b) {
            if (! preg_match('/\b(?:BSI|BCA|BRI|BNI|BTN|Mandiri|Muamalat|CIMB)\b/i', $b)) {
                continue;
            }
            foreach ([1, 2, 3] as $n) {
                $r = RekeningSheet::urai(implode(' ', array_slice($baris, $i, $n)));
                if ($r && $r['bank'] !== '' && strlen($r['nomor']) >= 10 && strlen($r['nomor']) <= 16) {
                    $r['nama'] = trim(preg_replace('/\b(?:transfer|tf|pembayaran|bayar|via|ke|dapat|melalui|mohon|atas)\b\s*:?/i', '', $r['nama']));
                    if (preg_match_all('/\p{L}/u', $r['nama']) >= 3 && mb_strlen($r['nama']) <= 60 && ! preg_match('/\d/', $r['nama'])) {
                        return ['bank' => $r['bank'], 'rekening_nomor' => $r['nomor'], 'rekening_nama' => preg_replace('/\s+/', ' ', $r['nama'])];
                    }
                }
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ bersama

    /** Jumlah baris harus sama dengan total nota; selisihnya dijadikan satu baris supaya mudah diperiksa. */
    private static function cocokkan(array $r): array
    {
        $selisih = $r['total'] - self::jumlah($r['items']);
        if ($r['total'] <= 0 || $selisih === 0) {
            return $r;
        }
        if (! $r['items']) {
            $r['items'][] = self::item('', '', 1, 'paket', $r['total']);

            return $r;
        }
        $r['items'][] = self::item($selisih > 0 ? 'Biaya lain / belum terbaca' : 'Potongan / selisih baca', 'Selisih rincian dengan total nota, periksa lagi', 1, 'paket', $selisih, true);
        $r['catatan'][] = 'rincian selisih '.self::rp($selisih).' dari total, ditaruh di satu baris terpisah';

        return $r;
    }

    /** Baris biaya & diskon dilebur ke barangnya, dipakai bila rincian terlalu panjang untuk satu form. */
    public static function ringkas(array $items): array
    {
        $barang = array_values(array_filter($items, fn ($i) => empty($i['biaya'])));
        $biaya = array_values(array_filter($items, fn ($i) => ! empty($i['biaya'])));
        if (! $barang || ! $biaya) {
            return $items;
        }
        $total = self::jumlah($items);
        if (count($barang) === 1 && $total > 0) {
            $b = $barang[0];
            $bulat = is_int($b['volume']) && $total % $b['volume'] === 0;
            $b['spesifikasi'] = trim(($bulat ? '' : $b['volume'].' '.$b['satuan'].'. ').$b['spesifikasi'].' (termasuk biaya & diskon)');
            $b['harga'] = $bulat ? intdiv($total, $b['volume']) : $total;
            if (! $bulat) {
                $b['volume'] = 1;
                $b['satuan'] = 'paket';
            }

            return [$b];
        }
        $barang[] = self::item('Ongkir, biaya & diskon', implode(', ', array_unique(array_column($biaya, 'jenis'))), 1, 'paket', self::jumlah($biaya), true);

        return $barang;
    }

    public static function jumlah(array $items): int
    {
        return (int) array_sum(array_map(fn ($i) => (int) round($i['volume'] * $i['harga']), $items));
    }

    /** "Pembelian Vitamin C dan Parfum" / "Pembelian Kertas A4, Foam, dan lainnya" */
    public static function perihalDariItem(array $items): string
    {
        $nama = array_values(array_unique(array_filter(array_map(
            fn ($i) => empty($i['biaya']) ? self::namaPendek($i['jenis']) : '', $items,
        ))));
        if (! $nama) {
            return '';
        }
        $teks = match (count($nama)) {
            1 => $nama[0],
            2 => $nama[0].' dan '.$nama[1],
            default => $nama[0].', '.$nama[1].', dan Lainnya',
        };

        return preg_match('/^(?:service|servis|jasa|biaya|sewa|cetak|laundry|bayar|tagihan)\b/i', $teks) ? $teks : 'Pembelian '.$teks;
    }

    /** Beberapa kata pertama nama produk, tanpa kata promosi dan keterangan setelah tanda pisah. */
    public static function namaPendek(string $nama): string
    {
        $n = preg_replace('/[\[(].*?[\])]/u', ' ', $nama);
        $n = trim(preg_split('/\s[-–|\/]+\s|\|\||,/u', $n)[0]);
        $n = trim(preg_replace('/\b(?:grosir|promo|termurah|original|ready stock|cod)\b/i', ' ', $n)) ?: $nama;
        $n = preg_replace('/^\d+\s*(?:box|pcs|pack|dus|lusin)\s+/i', '', $n) ?: $n;
        $kata = preg_split('/\s+/', trim($n));

        return self::kapital(rtrim(implode(' ', array_slice($kata, 0, 6)), ' -&|/(+'));
    }

    private static function item(string $jenis, string $spek, int|float $vol, string $satuan, int $harga, bool $biaya = false): array
    {
        return ['jenis' => $jenis, 'spesifikasi' => $spek === $jenis ? '' : $spek, 'volume' => $vol ?: 1, 'satuan' => $satuan, 'harga' => $harga, 'biaya' => $biaya];
    }

    private static function singkat(string $s, int $maks): string
    {
        return mb_strlen($s) <= $maks ? $s : rtrim(mb_substr($s, 0, mb_strrpos(mb_substr($s, 0, $maks), ' ') ?: $maks), ' .,-');
    }

    /** SEMUA KAPITAL / semua kecil → Awal Kata; kode seperti A4, F4, LC-462 dibiarkan. */
    private static function kapital(string $s): string
    {
        if ($s !== mb_strtoupper($s) && $s !== mb_strtolower($s)) {
            return $s;
        }

        return implode(' ', array_map(
            fn ($k) => preg_match('/\d/', $k) ? mb_strtoupper($k) : mb_convert_case($k, MB_CASE_TITLE),
            explode(' ', $s),
        ));
    }

    private static function hapusSekali(string $s, string $cari): string
    {
        $p = strpos($s, $cari);

        return $p === false ? $s : substr($s, 0, $p).' '.substr($s, $p + strlen($cari));
    }

    private static function rp(int $n): string
    {
        return ($n < 0 ? '-' : '').'Rp'.number_format(abs($n), 0, ',', '.');
    }
}
