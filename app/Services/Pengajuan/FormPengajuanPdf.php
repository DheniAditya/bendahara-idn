<?php

namespace App\Services\Pengajuan;

use App\Models\Pengajuan;
use App\Support\Rupiah;
use App\Support\TanggalIndonesia;
use App\Support\Terbilang;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Tcpdf\Fpdi;
use TCPDF_FONTS;
use Throwable;

/**
 * Membuat Form Pengajuan Dana (A4 landscape, kop Yayasan IDN) dari nol dengan
 * layout yang sama seperti form Excel yang biasa dipakai.
 *
 * Koordinat ditulis dalam satuan pt sesuai form contoh ("Biaya Makan 16 - 22 November 2026"),
 * lalu diskalakan oleh x()/y()/s() supaya form memenuhi halaman.
 */
class FormPengajuanPdf
{
    private const SKALA = 1.1;

    private const OX = 80;   // posisi kiri hasil

    private const OY = 22;   // posisi atas hasil

    private const BIRU = [31, 111, 178];

    private const LINK = [5, 99, 193];

    private const ABU = [242, 242, 242];

    private const KUNING = [252, 243, 217];

    private const MERAH = [192, 0, 0];

    private Fpdi $pdf;

    private float $dy = 0; // pergeseran vertikal bila tabel rincian lebih tinggi dari contoh

    /** @var string[] */
    public array $warnings = [];

    public function __construct(private SignatureStore $signatures)
    {
    }

    private function x(float $v): float
    {
        return self::OX + ($v - 134) * self::SKALA;
    }

    private function y(float $v): float
    {
        return self::OY + ($v - 66) * self::SKALA + $this->dy;
    }

    private function s(float $v): float
    {
        return $v * self::SKALA;
    }

    /** Buat PDF dan simpan di disk lokal; mengembalikan path relatif disk 'local'. */
    public function generate(Pengajuan $p): string
    {
        $this->warnings = [];
        $this->dy = 0;
        $this->pdf = new Fpdi('L', 'pt', 'A4', true, 'UTF-8', false);
        $pdf = $this->pdf;
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);
        $pdf->setCellPaddings(2, 0, 2, 0);
        $pdf->SetTitle($p->judulPdf());
        $pdf->SetAuthor('Bendahara '.config('bendahara.unit'));
        $pdf->SetCreator(config('app.name'));
        $this->registerFonts();

        $pdf->AddPage('L', 'A4');
        $this->kop();
        $this->header($p);
        $this->items($p);
        $this->rekening($p);
        $this->integritas();
        $this->kesesuaian($p);
        $this->tandaTangan($p);
        $this->lampiranLink($p);
        $this->appendAttachments($p);

        $rel = "pengajuan/{$p->id}/".$p->namaFile();
        Storage::disk('local')->makeDirectory("pengajuan/{$p->id}");
        $pdf->Output(Storage::disk('local')->path($rel), 'F');

        return $rel;
    }

    // ------------------------------------------------------------------ font

    private array $fonts = [];

    private function registerFonts(): void
    {
        $dir = storage_path('app/private/tcpdf-fonts/');
        File::ensureDirectoryExists($dir);
        $map = [
            'R' => 'Caladea-Regular.ttf',
            'B' => 'Caladea-Bold.ttf',
            'I' => 'Caladea-Italic.ttf',
            'BI' => 'Caladea-BoldItalic.ttf',
        ];
        foreach ($map as $gaya => $ttf) {
            // Penamaan sama dengan TCPDF: "Caladea-Bold.ttf" → "caladeab".
            $nama = preg_replace('/[^a-z0-9_]/', '', strtolower(pathinfo($ttf, PATHINFO_FILENAME)));
            $nama = str_replace(['bold', 'oblique', 'italic', 'regular'], ['b', 'i', 'i', ''], $nama);
            if (! is_file($dir.$nama.'.php')) {
                $nama = TCPDF_FONTS::addTTFfont(resource_path('fonts/'.$ttf), 'TrueTypeUnicode', '', 32, $dir);
                if (! $nama) {
                    throw new \RuntimeException("Gagal memasang font {$ttf} untuk TCPDF.");
                }
            }
            $this->pdf->AddFont($nama, '', $dir.$nama.'.php');
            $this->fonts[$gaya] = $nama;
        }
    }

    private function font(string $gaya, float $size, bool $underline = false): void
    {
        $this->pdf->SetFont($this->fonts[$gaya], $underline ? 'U' : '', $this->s($size));
    }

    private function color(array $rgb): void
    {
        $this->pdf->SetTextColor(...$rgb);
    }

    /** Teks di dalam kotak (koordinat contoh). */
    private function text(float $x1, float $y1, float $x2, float $y2, string $txt, string $align = 'C', string $valign = 'M', bool $fit = false): void
    {
        $w = $this->s($x2 - $x1);
        $h = $this->s($y2 - $y1);
        $x = $this->x($x1);
        $y = $this->y($y1);
        $pdf = $this->pdf;
        // Tinggi satu baris tulisan. TCPDF tidak mencetak apa pun bila maxh
        // lebih kecil dari satu baris, jadi kotak pendek / rata atas dicetak tanpa maxh.
        $baris = $pdf->getFontSize() * $pdf->getCellHeightRatio();

        if ($valign === 'T' || $h < $baris + 0.5) {
            if ($valign !== 'T') {
                $tinggi = $pdf->getStringHeight($w, $txt);
                $y += ($valign === 'B' ? $h - $tinggi : ($h - $tinggi) / 2);
            }
            $pdf->MultiCell($w, 0, $txt, 0, $align, false, 1, $x, $y, true, 0, false, true, 0, 'T', false);

            return;
        }

        $pdf->MultiCell($w, $h, $txt, 0, $align, false, 1, $x, $y, true, 0, false, true, $h, $valign, $fit);
    }

    /** Kotak bergaris (opsional berisi warna). */
    private function box(float $x1, float $y1, float $x2, float $y2, ?array $fill = null, float $lw = 0.5): void
    {
        $pdf = $this->pdf;
        $pdf->SetLineWidth($lw);
        $pdf->SetDrawColor(0, 0, 0);
        if ($fill) {
            $pdf->SetFillColor(...$fill);
        }
        $pdf->Rect($this->x($x1), $this->y($y1), $this->s($x2 - $x1), $this->s($y2 - $y1), $fill ? 'DF' : 'D');
    }

    // ------------------------------------------------------------------ bagian form

    private function kop(): void
    {
        $pdf = $this->pdf;
        $pdf->Image(resource_path('pdf/logo-idn.png'), $this->x(132), $this->y(66), $this->s(51), $this->s(35), 'PNG');

        $this->color(self::LINK);
        $baris = [
            ['B', 10.8, 68.3, 'YAYASAN IDN (ISLAMIC DEVELOPMENT NETWORK)'],
            ['R', 5.1, 79.8, 'Akta Notaris No. 7 24 November 2025 Dedih A. Bashori, SH., M.Kn Menkumham AHU-0044669.AH.01.12. Tahun 2025'],
            ['R', 6.3, 86.5, 'Kp. Leuwijati RT.001 RW. 007, Desa Sukanegara, Kec. Jonggol, Kabupaten Bogor – 16830'],
            ['R', 6.3, 94.1, 'Telp. 0811-1999-9970 | Email: sekretariat@yayasanidn.or.id | Website: yayasanidn.or.id'],
        ];
        foreach ($baris as [$gaya, $size, $top, $txt]) {
            $this->font($gaya, $size, true);
            $this->text(318, $top, 618, $top + $size * 1.15, $txt, 'C', 'T');
        }
        $this->color([0, 0, 0]);

        // Garis pemisah di bawah kop dan logo, selebar tabel.
        $this->pdf->SetDrawColor(0, 0, 0);
        $this->pdf->SetLineWidth(0.75);
        $this->pdf->Line($this->x(134), $this->y(104.5), $this->x(754.8), $this->y(104.5));
    }

    private function header(Pengajuan $p): void
    {
        $this->font('R', 7);
        $this->text(134, 115.5, 400, 124, 'Nomor : '.($p->nomor ?? ''), 'L', 'M');
        $this->font('BI', 8.2);
        $this->text(560, 115.5, 754.8, 125, 'FORM PENGAJUAN DANA', 'R', 'M');

        $kolom = [[134, 230.2], [230.2, 326.3], [326.3, 504.9], [504.9, 754.8]];
        $judul = ['Tanggal Permintaan :', 'Diperlukan Tanggal :', 'Permintaan dari (SMK/SMP/ASRAMA/Lainnya):', 'Digunakan Untuk :'];
        $isi = [
            TanggalIndonesia::denganHari($p->tanggal),
            TanggalIndonesia::denganHari($p->diperlukan_tanggal),
            $p->permintaan_dari,
            $p->digunakan_untuk,
        ];
        foreach ($kolom as $i => [$a, $b]) {
            $this->box($a, 125.9, $b, 136.9, self::BIRU);
            $this->color([255, 255, 255]);
            $this->font('B', $i === 3 ? 7 : 6.3);
            $this->text($a, 125.9, $b, 136.9, $judul[$i]);
            $this->color([0, 0, 0]);
            $this->box($a, 136.9, $b, 147.8);
            $this->font('R', 6.3);
            $this->text($a, 136.9, $b, 147.8, $isi[$i], 'C', 'M', true);
        }
    }

    private function items(Pengajuan $p): void
    {
        $pdf = $this->pdf;
        $c = [134, 182.1, 278.3, 374.4, 422.5, 504.9, 557.7, 610.5, 754.8];
        $judul = ['No.', 'JENIS BARANG', 'SPESIFIKASI', 'VOLUME', 'SATUAN', 'HARGA', 'JUMLAH', 'ALASAN KEBUTUHAN'];
        for ($i = 0; $i < 8; $i++) {
            $this->box($c[$i], 157.8, $c[$i + 1], 180.7, self::BIRU);
            $this->color([255, 255, 255]);
            $this->font('B', 5.7);
            $this->text($c[$i], 157.8, $c[$i + 1], 180.7, $judul[$i]);
        }
        $this->color([0, 0, 0]);

        $items = $p->items->values();
        $jumlahBaris = max(10, $items->count());

        // Tinggi tiap baris (satuan contoh): minimal 11.4, bertambah bila teks membungkus.
        $tinggi = [];
        for ($i = 0; $i < $jumlahBaris; $i++) {
            $it = $items[$i] ?? null;
            $h = 11.4;
            if ($it) {
                foreach ([[$it->jenis, 1, 7], [$it->spesifikasi ?? '', 2, 6.3]] as [$txt, $col, $size]) {
                    $this->font('R', $size);
                    $need = $pdf->getStringHeight($this->s($c[$col + 1] - $c[$col]), (string) $txt) / self::SKALA + 2;
                    $h = max($h, $need);
                }
            }
            $tinggi[] = $h;
        }
        $mulai = 180.7;
        $akhir = $mulai + array_sum($tinggi);
        $contohAkhir = 303.0; // akhir 10 baris pada form contoh

        $y = $mulai;
        foreach ($tinggi as $i => $h) {
            $it = $items[$i] ?? null;
            for ($k = 0; $k < 7; $k++) {
                $this->box($c[$k], $y, $c[$k + 1], $y + $h);
            }
            $this->font('R', 6.3);
            $this->text($c[0], $y, $c[1], $y + $h, (string) ($i + 1));
            if ($it) {
                $this->font('R', 7);
                $this->text($c[1], $y, $c[2], $y + $h, $it->jenis, 'L');
                $this->font('R', 6.3);
                $this->text($c[2], $y, $c[3], $y + $h, (string) $it->spesifikasi, 'L');
                $this->text($c[3], $y, $c[4], $y + $h, $it->volumeText());
                $this->text($c[4], $y, $c[5], $y + $h, (string) $it->satuan);
                $this->text($c[5], $y, $c[6], $y + $h, Rupiah::format($it->harga), 'C', 'M', true);
            }
            $this->font('R', 6.3);
            $this->text($c[6], $y, $c[7], $y + $h, Rupiah::format($it?->jumlah ?? 0), 'R', 'M', true);
            $y += $h;
        }

        // Alasan kebutuhan (sel gabungan)
        $this->box($c[7], $mulai, $c[8], $akhir);
        $this->font('R', 7);
        $alasan = $p->alasan_kebutuhan ?: 'Anggaran Untuk '.$p->digunakan_untuk;
        $this->text($c[7], $mulai, $c[8], $akhir, $alasan, 'L', 'M');

        // TOTAL
        $t1 = $akhir;
        $t2 = $t1 + 11.0;
        $this->box(134, $t1, 557.7, $t2);
        $this->font('B', 7);
        $this->text(134, $t1, 557.7, $t2, 'TOTAL');
        $this->box(557.7, $t1, 610.5, $t2);
        $this->text(557.7, $t1, 610.5, $t2, Rupiah::format($p->total), 'R', 'M', true);
        $this->box(610.5, $t1, 754.8, $t2);
        $this->font('R', 7);
        $this->text(610.5, $t1, 754.8, $t2, 'Sumber Dana: '.$p->sumber_dana, 'L');

        // TERBILANG
        $b2 = $t2 + 10.9;
        $this->box(134, $t2, 326.3, $b2);
        $this->box(326.3, $t2, 754.8, $b2);
        $this->font('BI', 7);
        $this->text(134, $t2, 326.3, $b2, 'TERBILANG :');
        $this->text(326.3, $t2, 754.8, $b2, Terbilang::rupiah($p->total), 'C', 'M', true);

        // Bagian bawah digeser sebanyak kelebihan tinggi tabel.
        $this->dy += max(0, $akhir - $contohAkhir) * self::SKALA;
    }

    private function rekening(Pengajuan $p): void
    {
        $this->font('R', 6.3);
        $this->text(210, 327.3, 275, 334, 'Ditransfer ke', 'L', 'T');
        $baris = [$p->bank, 'a/n '.$p->rekening_nama, $p->rekening_nomor];
        foreach ($baris as $i => $txt) {
            $top = 330.2 + $i * 7.6;
            $this->text(277, $top, 600, $top + 7.2, $txt, 'L', 'T');
        }
    }

    private function integritas(): void
    {
        $this->font('BI', 7.6);
        $this->text(610.5, 347.0, 754.8, 355.5, 'Bismillahirrahmanirrahim', 'L', 'T');
        $this->font('B', 6.3, true);
        $this->text(610.5, 358.5, 754.8, 365.5, 'PERNYATAAN INTEGRITAS', 'L', 'T');
        $this->box(610.5, 366.3, 754.8, 427.3);
        $this->font('I', 5.7);
        $teks = 'Dengan ini pihak yang mengajukan menyatakan bahwa nilai dan rincian pada pengajuan dana ini adalah wajar, '
            .'tidak mengandung unsur mark-up harga, dan tidak terdapat benturan kepentingan (conflict of interest) antara '
            .'pihak pengaju dengan pihak penyedia barang/jasa. Apabila di kemudian hari ditemukan pelanggaran atas '
            .'pernyataan ini, pihak pengaju bersedia bertanggung jawab sesuai ketentuan yang berlaku di Yayasan IDN.';
        $this->pdf->setCellHeightRatio(1.05);
        $this->text(610.5, 368.5, 754.8, 426, $teks, 'J', 'T');
        $this->pdf->setCellHeightRatio(1.25);
    }

    private function kesesuaian(Pengajuan $p): void
    {
        $this->box(134, 366.3, 557.7, 377.3, self::BIRU);
        $this->color([255, 255, 255]);
        $this->font('B', 7);
        $this->text(134, 366.3, 557.7, 377.3, 'KESESUAIAN ANGGARAN RKA');
        $this->color([0, 0, 0]);

        $c = [134, 230.2, 326.3, 422.5, 504.9, 557.7];
        $judul = ['Kode Anggaran RKA', 'Pagu Anggaran RKA (Rp)', 'Total Terpakai (Rp)', 'Nilai Pengajuan (Rp)', 'Sisa Anggaran (Rp)'];

        $nonRka = $p->isNonRka() || $p->rka_status === 'non_rka';
        $isi = $nonRka
            ? ['Non RKA', '-', '-', Rupiah::format($p->total), '-']
            : [
                (string) $p->rka_kode,
                $p->rka_pagu === null ? '' : Rupiah::format($p->rka_pagu),
                $p->rka_terpakai === null ? '' : Rupiah::format($p->rka_terpakai),
                Rupiah::format($p->total),
                $p->rka_sisa === null ? '' : Rupiah::format($p->rka_sisa),
            ];

        for ($i = 0; $i < 5; $i++) {
            $this->box($c[$i], 377.3, $c[$i + 1], 387.3, self::ABU);
            $this->font('B', 5.7);
            $this->text($c[$i], 377.3, $c[$i + 1], 387.3, $judul[$i], 'C', 'M', true);

            $this->box($c[$i], 387.3, $c[$i + 1], 397.3, $i === 3 ? self::KUNING : null);
            $this->font($i === 4 ? 'B' : 'R', 6.3);
            if ($i === 4 && ! $nonRka && ($p->rka_sisa ?? 0) < 0) {
                $this->color(self::MERAH);
            }
            $this->text($c[$i], 387.3, $c[$i + 1], 397.3, $isi[$i], 'C', 'M', true);
            $this->color([0, 0, 0]);
        }

        $this->font('I', 5.1);
        $this->text(134, 398.8, 557.7, 405, '*Sisa Anggaran = Pagu − Total Terpakai − Nilai Pengajuan. Nilai negatif (merah) berarti pengajuan melebihi pagu RKA.', 'L', 'T');

        $this->box(134, 407.3, 557.7, 417.3, self::ABU);
        $this->font('B', 6.3);
        $this->text(134, 407.3, 557.7, 417.3, 'Status Kesesuaian (beri tanda "X" pada salah satu kotak) :', 'L');

        $status = $nonRka ? 'non_rka' : $p->rka_status;
        $opsi = [
            ['sesuai', 'Sesuai RKA', 'Nilai pengajuan masih dalam sisa pagu anggaran RKA.'],
            ['melebihi', 'Melebihi RKA', 'Nilai pengajuan melebihi sisa pagu anggaran RKA (butuh persetujuan khusus).'],
            ['non_rka', 'Non RKA', 'Kebutuhan belum / tidak dianggarkan dalam RKA.'],
        ];
        $pdf = $this->pdf;
        foreach ($opsi as $i => [$kode, $label, $ket]) {
            $top = 417.3 + $i * 10;
            $this->box(134, $top, 557.7, $top + 10, null, 0.3);
            // kotak centang
            $bx = $this->x(154);
            $by = $this->y($top + 1.8);
            $bs = $this->s(6.4);
            $pdf->SetLineWidth(0.6);
            $pdf->Rect($bx, $by, $bs, $bs, 'D');
            if ($status === $kode) {
                $pdf->SetLineWidth(1.0);
                $pdf->Line($bx + 1.3, $by + 1.3, $bx + $bs - 1.3, $by + $bs - 1.3);
                $pdf->Line($bx + $bs - 1.3, $by + 1.3, $bx + 1.3, $by + $bs - 1.3);
            }
            $this->font('B', 6.3);
            $this->text(182.1, $top, 278.3, $top + 10, $label, 'L');
            $this->font('I', 5.7);
            $this->text(278.3, $top, 557.7, $top + 10, $ket, 'L');
        }
    }

    private function tandaTangan(Pengajuan $p): void
    {
        $cfg = config('bendahara.penandatangan');
        $tgl = TanggalIndonesia::panjang($p->tanggal);
        $kolom = [[182.1, 'bendahara'], [326.3, 'kepala_unit']];
        if ($ketiga = $p->ttdKetigaEfektif()) {
            $kolom[] = [490.0, $ketiga];
        }

        foreach ($kolom as [$cx, $key]) {
            $info = $cfg[$key];
            $a = $cx - 70;
            $b = $cx + 70;
            $this->font('B', 7);
            $this->text($a, 459.0, $b, 467.0, $info['judul'], 'C', 'T');

            $img = $this->signatures->path($key);
            if ($img) {
                $this->pdf->Image($img, $this->x($cx - 47.5), $this->y(467.5), $this->s(95), $this->s(41),
                    'PNG', '', '', false, 300, '', false, false, 0, 'CB');
            } elseif (in_array($key, ['bendahara', 'kepala_unit', 'direktur'], true)) {
                $this->warnings[] = "Tanda tangan {$info['nama']} tidak ditemukan di folder Drive.";
            }

            $this->font('I', 7);
            $this->text($a, 508.0, $b, 516.0, $info['jabatan'], 'C', 'T');
            $this->font('B', 7);
            $this->text($a, 519.0, $b, 527.0, $info['nama'], 'C', 'T');
            $this->font('R', 6.3);
            $this->text($a, 530.0, $b, 537.5, $info['tempat'].', '.$tgl, 'C', 'T');
        }
    }

    private function lampiranLink(Pengajuan $p): void
    {
        if (! $p->lampiran_teks && ! $p->lampiran_link) {
            return;
        }
        $pdf = $this->pdf;
        $pdf->SetXY($this->x(134), $this->y(546));
        if ($p->lampiran_teks) {
            $this->font('R', 7);
            $pdf->Write($this->s(9), $p->lampiran_teks.' ');
        }
        if ($p->lampiran_link) {
            $this->color(self::LINK);
            $this->font('R', 7, true);
            $pdf->Write($this->s(9), $p->lampiran_link, $p->lampiran_link);
            $this->color([0, 0, 0]);
        }
    }

    /** Gabungkan lampiran (PDF / gambar) di belakang form. */
    private function appendAttachments(Pengajuan $p): void
    {
        $pdf = $this->pdf;
        foreach ($p->lampiran_files ?? [] as $f) {
            $path = Storage::disk('local')->path($f['path']);
            if (! is_file($path)) {
                continue;
            }
            $nama = $f['name'] ?? basename($path);
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            try {
                if ($ext === 'pdf') {
                    $n = $pdf->setSourceFile($path);
                    for ($i = 1; $i <= $n; $i++) {
                        $tpl = $pdf->importPage($i);
                        $size = $pdf->getTemplateSize($tpl);
                        $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                        $pdf->useTemplate($tpl);
                    }
                } elseif (in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
                    [$iw, $ih] = getimagesize($path);
                    $orient = $iw > $ih ? 'L' : 'P';
                    $pdf->AddPage($orient, 'A4');
                    $m = 28;
                    $pdf->Image($path, $m, $m, $pdf->getPageWidth() - 2 * $m, $pdf->getPageHeight() - 2 * $m,
                        '', '', '', true, 300, '', false, false, 0, 'CM');
                }
            } catch (Throwable $e) {
                $this->warnings[] = "Lampiran \"{$nama}\" tidak bisa digabung ({$e->getMessage()}). "
                    .'Coba simpan ulang PDF-nya (Print → Save as PDF) atau unggah sebagai gambar.';
            }
        }
    }
}
