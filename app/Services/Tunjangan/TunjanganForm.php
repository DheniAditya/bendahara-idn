<?php

namespace App\Services\Tunjangan;

use App\Services\Pdf\PdfAnnotations;
use App\Services\Pdf\PdfLayout;
use App\Support\TanggalIndonesia;

/**
 * Membaca Form Tunjangan Yayasan IDN (kesejahteraan kesehatan rawat jalan/inap, atau non kesehatan:
 * pernikahan, kelahiran anak, kematian keluarga). Form ini tidak punya nomor, tabel barang, maupun
 * tabel Kesesuaian RKA. Nilai dicari per baris label ("Nama  :  ...") memakai posisi teks, termasuk
 * anotasi yang diketik SDM (mis. "Nominal Yang disetujui").
 */
class TunjanganForm
{
    /** Label di kolom kiri => kunci hasil. */
    private const LABEL = [
        'nama' => 'nama',
        'nomor rekening' => 'rekening',
        'jabatan' => 'jabatan',
        'total pengajuan' => 'total_pengajuan',
        'tanggal' => 'tanggal',
        'sisa tunjangan' => 'sisa_tunjangan',
        'nominal yang disetujui' => 'nominal_disetujui',
        'hasil diagnosa' => 'diagnosa',
        'rumah sakit' => 'rumah_sakit',
        '- menikah' => 'menikah',
        '- melahirkan' => 'melahirkan',
        '- normal' => 'bersalin_normal',
        '- caesar' => 'bersalin_caesar',
        '- duka' => 'duka',
        "- ta'ziah" => 'taziah',
        '- pemakaman' => 'pemakaman',
    ];

    private const BANK = ['BSI', 'BRI', 'BNI', 'BCA', 'BTN', 'MANDIRI', 'MUAMALAT', 'CIMB', 'BPD', 'JATENG', 'DANAMON', 'PERMATA', 'BJB', 'MEGA SYARIAH'];

    public array $warnings = [];

    public function __construct(public PdfLayout $l, private array $annots = [])
    {
    }

    public static function fromFile(string $path): self
    {
        return new self(PdfLayout::fromFile($path), PdfAnnotations::freeText($path)[1] ?? []);
    }

    /** Apakah halaman pertama berjudul FORM TUNJANGAN. */
    public function adalahTunjangan(): bool
    {
        return (bool) $this->l->find('FORM TUNJANGAN');
    }

    /**
     * @return array{jenis:string, nama:string, nama_form:string, bank:string, rekening_nomor:string,
     *     nominal:int, total_pengajuan:int, nominal_disetujui:int, tanggal_form:?string, cari_rka:string,
     *     diagnosa:string, rumah_sakit:string, judul:string, _warnings:string[]}
     */
    public function data(): array
    {
        $this->warnings = [];
        $nilai = $this->nilaiPerLabel();
        $judul = $this->judul();

        // Jenis tunjangan
        if (str_contains($judul, 'NON KESEHATAN')) {
            $jenis = match (true) {
                self::rupiah($nilai['menikah'] ?? '') > 0 => 'Pernikahan',
                self::rupiah($nilai['melahirkan'] ?? '') > 0,
                self::rupiah($nilai['bersalin_normal'] ?? '') > 0,
                self::rupiah($nilai['bersalin_caesar'] ?? '') > 0 => 'Kelahiran',
                self::rupiah($nilai['duka'] ?? '') > 0,
                self::rupiah($nilai['taziah'] ?? '') > 0,
                self::rupiah($nilai['pemakaman'] ?? '') > 0 => 'Kematian',
                default => 'Kesejahteraan',
            };
            $cariRka = 'Tunjangan Lainnya';
        } else {
            $inap = str_contains($judul, 'RAWAT INAP') || $this->l->find('Rawat Inap');
            $jenis = $inap ? 'Kesehatan Rawat Inap' : 'Kesehatan Rawat Jalan';
            $cariRka = 'Tunjangan '.$jenis;
        }
        if ($jenis === 'Kesejahteraan') {
            $this->warnings[] = 'Jenis tunjangan (pernikahan / kelahiran / kematian) tidak terbaca; periksa perihalnya.';
        }

        $namaForm = trim($nilai['nama'] ?? '');
        $nama = self::tanpaGelar($namaForm);
        [$bank, $nomor] = $this->rekening($nilai['rekening'] ?? '');

        $total = self::rupiah($nilai['total_pengajuan'] ?? '');
        $disetujui = self::rupiah($nilai['nominal_disetujui'] ?? '');
        $nominal = $disetujui ?: $total;
        if (! $disetujui) {
            $this->warnings[] = '"Nominal Yang disetujui" kosong, jadi nominal diambil dari Total Pengajuan.';
        } elseif ($total && $disetujui !== $total) {
            $this->warnings[] = 'Nominal yang disetujui ('.number_format($disetujui, 0, ',', '.')
                .') berbeda dengan total pengajuan ('.number_format($total, 0, ',', '.').').';
        }
        if (str_starts_with($jenis, 'Kesehatan') && trim($nilai['diagnosa'] ?? '') === '') {
            $this->warnings[] = 'Hasil Diagnosa di form kosong.';
        }
        if ($nama === '') {
            $this->warnings[] = 'Nama pemohon tidak terbaca.';
        }
        if ($nomor === '') {
            $this->warnings[] = 'Nomor rekening tidak terbaca.';
        }

        $tanggal = null;
        if (($t = trim($nilai['tanggal'] ?? '')) !== '' && ($d = TanggalIndonesia::parse($t))) {
            $tanggal = $d->format('Y-m-d');
            if ($d > new \DateTimeImmutable('+7 days') || $d < new \DateTimeImmutable('-120 days')) {
                $this->warnings[] = "Tanggal di form ({$t}) janggal; periksa kembali.";
            }
        }

        return [
            'jenis' => $jenis,
            'nama' => $nama,
            'nama_form' => $namaForm,
            'bank' => $bank,
            'rekening_nomor' => $nomor,
            'nominal' => $nominal,
            'total_pengajuan' => $total,
            'nominal_disetujui' => $disetujui,
            'tanggal_form' => $tanggal,
            'cari_rka' => $cariRka,
            'diagnosa' => trim($nilai['diagnosa'] ?? ''),
            'rumah_sakit' => trim($nilai['rumah_sakit'] ?? ''),
            'judul' => self::perihal($jenis, $nama),
            '_warnings' => $this->warnings,
        ];
    }

    public static function perihal(string $jenis, string $nama): string
    {
        return trim("Tunjangan {$jenis} a.n {$nama}");
    }

    /** "Anta Alaka, S.Pd., M.Pd." → "Anta Alaka"; huruf kapital semua dirapikan. */
    public static function tanpaGelar(string $nama): string
    {
        $nama = trim(preg_replace('/\s+/u', ' ', $nama), " ()\t");
        $nama = trim(explode(',', $nama)[0]);
        $nama = preg_replace('/^(dr|drs|dra|ir|h|hj|ust|ustadz|ustadzah)\.?\s+/iu', '', $nama);
        if ($nama !== '' && mb_strtoupper($nama) === $nama) {
            $nama = mb_convert_case(mb_strtolower($nama), MB_CASE_TITLE);
        }

        return $nama;
    }

    public static function rupiah(string $s): int
    {
        // "Rp. 1.750.000" / "Rp1.000.000" / "RP 112.000" / "IDR 170,000.00"
        $s = preg_replace('/[,.]00$/', '', trim($s));
        $angka = preg_replace('/\D/', '', $s);

        return $angka === '' ? 0 : (int) $angka;
    }

    // ------------------------------------------------------------------ baca

    private function judul(): string
    {
        $teks = [];
        foreach ($this->l->runs as $r) {
            if ($r['y'] > $this->l->height * 0.75 && mb_strtoupper($r['text']) === $r['text']) {
                $teks[] = $r['text'];
            }
        }

        return mb_strtoupper(implode(' ', $teks));
    }

    /** @return array<string,string> kunci => teks nilai di kanan label */
    private function nilaiPerLabel(): array
    {
        $hasil = [];
        foreach ($this->l->runs as $r) {
            $label = mb_strtolower(trim(rtrim(trim($r['text']), ':')));
            $label = preg_replace('/\s+/u', ' ', $label);
            if (! isset(self::LABEL[$label]) || $r['x'] > 150) {
                continue;
            }
            $kunci = self::LABEL[$label];
            if (isset($hasil[$kunci]) && $hasil[$kunci] !== '') {
                continue;
            }
            $hasil[$kunci] = $this->nilaiSebaris($r);
        }

        return $hasil;
    }

    /** Gabungkan teks (dan anotasi) yang sebaris dengan label, di sebelah kanan titik dua. */
    private function nilaiSebaris(array $label): string
    {
        $y = $label['y'];
        $tol = max(2.2, $label['size'] * 0.45);
        $bagian = [];
        foreach ($this->l->runs as $r) {
            if ($r === $label || abs($r['y'] - $y) > $tol || $r['x'] < $label['x'] + 60) {
                continue;
            }
            $t = trim($r['text']);
            if ($t === ':' || $t === '') {
                continue;
            }
            $bagian[$r['x']] = ltrim($t, ': ');
        }
        $tengah = $y + $label['size'] * 0.35;
        foreach ($this->annots as $a) {
            $c = ($a['y1'] + $a['y2']) / 2;
            if (abs($c - $tengah) <= max(5.0, ($a['y2'] - $a['y1']) * 0.35) && $a['x1'] > $label['x'] + 60 && $a['x1'] < 400) {
                $bagian[$a['x1']] = $a['text'];
            }
        }
        ksort($bagian);

        return trim(implode(' ', $bagian));
    }

    /** @return array{0:string,1:string} bank, nomor */
    private function rekening(string $teks): array
    {
        $nomor = preg_match('/\d[\d\s.-]{5,}\d/', $teks, $m) ? preg_replace('/\D/', '', $m[0]) : '';
        foreach (self::BANK as $b) {
            if (preg_match('/\b'.preg_quote($b, '/').'\b/i', $teks)) {
                return [$b === 'MANDIRI' ? 'Mandiri' : ($b === 'MUAMALAT' ? 'Muamalat' : $b), $nomor];
            }
        }
        if ($nomor !== '') {
            $this->warnings[] = 'Nama bank tidak tertulis di form; diasumsikan BSI.';
        }

        return ['BSI', $nomor];
    }

    // ------------------------------------------------------------------ tanda tangan "Disetujui oleh"

    /**
     * Kolom "Disetujui oleh" (Kepala Unit): titik tengah, ruang tanda tangan, dan isian titik-titik nama.
     *
     * @return array{cx:float, bawah:float, atas:float, signed:bool, titik:?array, nama:?array}|null
     */
    public function slotDisetujui(): ?array
    {
        $kepala = null;
        foreach ($this->l->runs as $r) {
            if (str_contains(mb_strtolower($r['text']), 'disetujui')) {
                $kepala = $r;
            }
        }
        if (! $kepala) {
            return null;
        }
        $cx = ($kepala['x'] + $this->l->runEnd($kepala)) / 2;
        $kiri = $cx - 62;
        $kanan = $cx + 62;

        // Baris-baris teks di kolom ini di bawah judul kolom, dari atas ke bawah.
        $baris = [];
        foreach ($this->l->runs as $r) {
            $rx = ($r['x'] + $this->l->runEnd($r)) / 2;
            if ($r['y'] < $kepala['y'] - 1 && $r['y'] > $kepala['y'] - 140 && $rx > $kiri - 20 && $rx < $kanan + 20
                && ! str_starts_with(trim($r['text']), '*')) {
                $baris[] = $r;
            }
        }
        usort($baris, fn ($a, $b) => $b['y'] <=> $a['y']);

        // Ruang tanda tangan = jarak vertikal terbesar antara dua baris berurutan.
        $atasY = $kepala['y'];
        $best = null;
        foreach ($baris as $r) {
            $gap = $atasY - ($r['y'] + $r['size']);
            if ($best === null || $gap > $best['gap']) {
                $best = ['gap' => $gap, 'atas' => $atasY - 2, 'bawah' => $r['y'] + $r['size'] * 1.05];
            }
            $atasY = $r['y'];
        }
        if ($best === null) {
            $best = ['gap' => 50, 'atas' => $kepala['y'] - 4, 'bawah' => $kepala['y'] - 54];
        }

        $titik = null;
        $nama = null;
        foreach ($baris as $r) {
            if (preg_match('/\.{6,}|…{2,}/u', $r['text'])) {
                $titik = $r;
            } elseif (preg_match('/salim/i', $r['text'])) {
                $nama = $r;
            }
        }

        $signed = false;
        foreach ($this->l->images as $im) {
            $imx = $im['x'] + $im['w'] / 2;
            $imy = $im['y'] + $im['h'] / 2;
            if ($imx > $kiri && $imx < $kanan && $imy > $best['bawah'] - 8 && $imy < $best['atas'] + 8
                && $im['w'] > 15 && $im['h'] > 10) {
                $signed = true;
            }
        }

        return ['cx' => $cx, 'bawah' => $best['bawah'], 'atas' => $best['atas'], 'signed' => $signed,
            'titik' => $titik, 'nama' => $nama];
    }
}
