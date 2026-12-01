<?php

namespace App\Services\Surat;

use App\Models\Surat;
use App\Services\Pdf\PdfFonts;
use App\Services\Pengajuan\SignatureStore;
use App\Support\Rupiah;
use App\Support\TanggalIndonesia;
use App\Support\Terbilang;
use Illuminate\Support\Facades\Storage;
use App\Services\Pdf\Tcpdf as TCPDF;

/**
 * Surat Permohonan Pencairan Dana (KU.02), Letter, meniru "TEMPLATE Surat Permohonan
 * Pencairan Dana.pdf": halaman 1 surat + ringkasan dana + tanda tangan, halaman 2 dst.
 * tembusan + tabel lampiran dengan link form di Drive. Font DM Sans (pengganti Google Sans).
 */
class SuratPdf
{
    private const SIZE = 10.99;

    private const BARIS = 15.0;

    private const LATAR = [248, 250, 253];   // header tabel & kotak tanda tangan

    private const ZEBRA = [246, 248, 249];

    private const CHIP = [232, 234, 237];

    private const MERAH_IKON = [252, 65, 61];

    /** Kolom lampiran: No | No. Pengajuan | Deskripsi | Pemohon | Penerima | Nominal | Link */
    private const KOLOM = [59.25, 93.0, 169.5, 273.0, 356.25, 445.5, 539.25, 584.25];

    private TCPDF $pdf;

    private array $f = [];

    /** @var string[] */
    public array $warnings = [];

    public function __construct(private SignatureStore $signatures)
    {
    }

    public function generate(Surat $s): string
    {
        $this->warnings = [];
        $pdf = $this->pdf = new TCPDF('P', 'pt', 'LETTER', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(72, 72, 72);
        $pdf->SetAutoPageBreak(false);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->setCellHeightRatio(self::BARIS / self::SIZE);
        $pdf->SetTitle($s->judul());
        $pdf->SetAuthor('Bendahara '.config('bendahara.unit'));
        $pdf->SetCreator(config('app.name'));
        $this->f = PdfFonts::register($pdf, 'dmsans');

        $pdf->AddPage();
        $this->halamanSurat($s);
        $pdf->AddPage();
        $this->lampiran($s);

        $rel = "surat/{$s->id}/".$s->namaFile();
        Storage::disk('local')->makeDirectory("surat/{$s->id}");
        $pdf->Output(Storage::disk('local')->path($rel), 'F');

        return $rel;
    }

    // ------------------------------------------------------------------ halaman 1

    private function halamanSurat(Surat $s): void
    {
        $pdf = $this->pdf;
        $pdf->Image(resource_path('pdf/kop-surat.png'), 33.5, -5.6, 547.5, 125.9, 'PNG');

        $this->font('R');
        $y = 113;
        foreach (['Sifat: Terbatas (T)', 'Lampiran: 1 (satu)', 'Perihal: Permohonan Eksekusi Pencairan Dana (KU.02)'] as $t) {
            $this->baris(72, $y, $t);
            $y += self::BARIS;
        }
        $y += self::BARIS;
        $this->baris(72, $y, 'Kepada Ykh:');
        $y += self::BARIS;
        foreach (config('bendahara.surat.kepada') as $t) {
            $this->baris(72, $y, $t);
            $y += self::BARIS;
        }

        $y += self::BARIS;
        $y = $this->paragraf($y, '<i>Assalamu’alaikum Warahmatullahi Wabarakatuh,</i><br>'
            .'Segala puji bagi Allah <i>Subhanahu wa Ta\'ala</i> atas segala nikmat-Nya. <i>Shalawat</i> serta salam '
            .'semoga senantiasa tercurah kepada Baginda Nabi Muhammad <i>Shallallahu \'alaihi wa Sallam</i>.');
        $y = $this->paragraf($y + 6, 'Dengan hormat, menindaklanjuti proses verifikasi internal pada Unit Solo, kami mengajukan '
            .'permohonan eksekusi pencairan dana atas pengajuan yang telah disetujui oleh pimpinan unit. '
            .'Adapun ringkasan dana yang dimohonkan adalah sebagai berikut:');

        // Ringkasan dana
        $ringkasan = [
            ['1.', 'Pengajuan Dana SPP', $s->total_spp],
            ['2.', 'Pengajuan Dana Daftar Ulang', $s->total_daftar_ulang],
            ['3.', 'Pengajuan Dana Titipan', $s->total_titipan],
            ['', 'TOTAL PENGAJUAN', $s->total],
        ];
        foreach ($ringkasan as [$no, $label, $nilai]) {
            $this->font('R');
            if ($no !== '') {
                $this->baris(78, $y, $no);
            }
            $this->baris(96, $y, $label);
            $this->baris(288, $y, ': '.self::rp($nilai));
            $y += self::BARIS;
        }
        $this->font('I');
        $pdf->MultiCell(254, 0, '( '.Terbilang::rupiah($s->total).' )', 0, 'L', false, 1, 288, $y);
        $y = $pdf->GetY() + 15;

        $y = $this->paragraf($y, 'Dana tersebut mohon dapat diproses melalui pemindahbukuan (debet) dari rekening '
            .'<b>BSI Yayasan IDN Solo</b> ke rekening penerima sebagaimana tercantum dalam lampiran rekapitulasi.');
        $y = $this->paragraf($y + 6, 'Demikian permohonan ini kami sampaikan. Atas bantuan dan kerjasamanya dalam mendukung '
            .'operasional unit, kami ucapkan <i>Jazakumullahu Khairan Katsiran</i>.<br><i>Wassalamu’alaikum Warahmatullahi Wabarakatuh.</i>');

        // Tanggal & tanda tangan
        $y = max($y + 15, 548);
        $this->font('R');
        $pdf->MultiCell(468, 0, TanggalIndonesia::panjang($s->tanggal).' / '.$s->tanggal_hijriah, 0, 'C', false, 1, 72, $y);
        $top = $y + 12;
        $this->kotakTandaTangan($top);
    }

    private function kotakTandaTangan(float $top): void
    {
        $pdf = $this->pdf;
        $cfg = config('bendahara.surat.penandatangan');
        $h1 = 27.7;
        $h2 = 87.8;
        $pdf->SetFillColor(...self::LATAR);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.75);
        foreach ([[72, 'bendahara'], [306, 'kepala_unit']] as [$x, $key]) {
            $pdf->Rect($x, $top, 234, $h1, 'DF');
            $pdf->Rect($x, $top + $h1, 234, $h2, 'DF');
            $this->font('R');
            $this->baris($x + 9, $top + 9, $cfg[$key]['judul']);

            $img = $this->signatures->path($key);
            if ($img) {
                $pdf->Image($img, $x + 6, $top + $h1 - 16, 150, 84, 'PNG', '', '', false, 300, '', false, false, 0, 'LB');
            } else {
                $this->warnings[] = "Tanda tangan {$cfg[$key]['nama']} tidak ditemukan di folder Drive.";
            }
            $this->baris($x + 9, $top + $h1 + 54.5, $cfg[$key]['nama']);
            $this->baris($x + 9, $top + $h1 + 69.5, $cfg[$key]['jabatan']);
        }
    }

    // ------------------------------------------------------------------ lampiran

    private function lampiran(Surat $s): void
    {
        $pdf = $this->pdf;
        $this->font('R');
        $this->baris(72, 72, 'Tembusan:');
        $this->baris(78, 87, '1.   Bidang Keuangan');
        $this->baris(78, 102, '2.   Arsip Internal Unit/Sekolah');
        $this->baris(72, 162, 'LAMPIRAN: DAFTAR RINCIAN EKSEKUSI PEMBAYARAN');

        $k = self::KOLOM;
        $atas = 177;
        $bawah = 219.75;
        $pdf->SetFillColor(...self::LATAR);
        $pdf->Rect($k[0], $atas, $k[7] - $k[0], $bawah - $atas, 'F');
        $judul = ['No', "No.\nPengajuan", "Deskripsi\nKeperluan", 'Pemohon', "Nama & Bank\nPenerima", 'Nominal (Rp)', 'Link'];
        foreach ($judul as $i => $t) {
            $this->sel($k[$i], $atas, $k[$i + 1], $bawah, $t, 'C');
        }
        $this->garisBaris($atas, $bawah);

        $y = $bawah;
        foreach (array_values($s->items) as $i => $it) {
            $isi = [
                (string) ($i + 1),
                self::nomorDuaBaris($it['nomor']),
                $it['perihal'],
                $it['pemohon'],
                $it['penerima'],
            ];
            // Tinggi baris = baris teks terbanyak × 15 + 9, minimal 27.75
            $n = 1;
            foreach ([1, 2, 3, 4] as $c) {
                $n = max($n, $this->jumlahBaris($isi[$c], $k[$c + 1] - $k[$c] - 4.5));
            }
            $h = max(27.75, $n * self::BARIS + 9);
            if ($y + $h > 720) {
                $pdf->AddPage();
                $y = 72;
            }
            if ($i % 2 === 1) {
                $pdf->SetFillColor(...self::ZEBRA);
                $pdf->Rect($k[1], $y, $k[6] - $k[1], $h, 'F');
            }
            $this->sel($k[0], $y, $k[1], $y + $h, $isi[0], 'C');
            for ($c = 1; $c <= 4; $c++) {
                $this->sel($k[$c], $y, $k[$c + 1], $y + $h, $isi[$c], 'L');
            }
            $this->sel($k[5], $y, $k[6], $y + $h, Rupiah::format($it['nominal']), 'R');
            if (! empty($it['link'])) {
                $this->chip($k[6], $y, $h, $it['link']);
            }
            $this->garisBaris($y, $y + $h);
            $y += $h;
        }

        // TOTAL
        if ($y + 27.75 > 720) {
            $pdf->AddPage();
            $y = 72;
        }
        $pdf->SetFillColor(...self::LATAR);
        $pdf->Rect($k[0], $y, $k[7] - $k[0], 27.75, 'F');
        $this->font('R');
        $this->sel($k[1], $y, $k[4], $y + 27.75, 'TOTAL', 'L', 102 - $k[1]);
        $this->sel($k[5], $y, $k[6], $y + 27.75, Rupiah::format($s->total), 'R');
        $pdf->SetLineWidth(0.75);
        $pdf->Rect($k[0], $y, $k[7] - $k[0], 27.75, 'D');
        $y += 27.75;

        $this->font('I');
        $pdf->MultiCell($k[7] - 72, 0, 'Dokumen ini diterbitkan secara digital dan sah untuk diproses lebih lanjut sesuai SOP Keuangan Yayasan IDN.',
            0, 'L', false, 1, 72, $y + 3.1);
    }

    /** Garis grid satu baris tabel. */
    private function garisBaris(float $y1, float $y2): void
    {
        $pdf = $this->pdf;
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.75);
        $k = self::KOLOM;
        $pdf->Line($k[0], $y1, $k[7], $y1);
        $pdf->Line($k[0], $y2, $k[7], $y2);
        foreach ($k as $x) {
            $pdf->Line($x, $y1, $x, $y2);
        }
    }

    /** Teks dalam sel, rata tengah vertikal. Kata yang terlalu lebar diperkecil supaya muat. */
    private function sel(float $x1, float $y1, float $x2, float $y2, string $teks, string $align, float $padKiri = 2.2): void
    {
        $pdf = $this->pdf;
        $lebar = $x2 - $x1 - ($align === 'C' ? 2 : $padKiri + 2.3);
        $pdf->SetFontSize($this->ukuranMuat($teks, $lebar));
        $tinggi = $pdf->getStringHeight($lebar, $teks);
        $x = $align === 'C' ? $x1 + 1 : $x1 + $padKiri;
        $pdf->MultiCell($lebar, 0, $teks, 0, $align, false, 1, $x, $y1 + max(0, ($y2 - $y1 - $tinggi) / 2));
        $pdf->SetFontSize(self::SIZE);
    }

    /** Ukuran huruf supaya kata terpanjang muat selebar kolom (tidak dipotong). */
    private function ukuranMuat(string $teks, float $lebar): float
    {
        $pdf = $this->pdf;
        $pdf->SetFontSize(self::SIZE);
        $size = self::SIZE;
        foreach (preg_split('/\s+/', $teks) as $kata) {
            $w = $pdf->GetStringWidth($kata);
            if ($w > $lebar) {
                $size = min($size, self::SIZE * $lebar / $w * 0.98);
            }
        }

        return $size;
    }

    private function jumlahBaris(string $teks, float $lebar): int
    {
        $pdf = $this->pdf;
        $pdf->SetFontSize($this->ukuranMuat($teks, $lebar));
        $n = $pdf->getStringHeight($lebar, $teks) / ($pdf->getFontSize() * $pdf->getCellHeightRatio());
        $pdf->SetFontSize(self::SIZE);

        return max(1, (int) round($n));
    }

    /** Chip "PDF Fo…" berlink ke form di Drive. */
    private function chip(float $x, float $y, float $h, string $url): void
    {
        $pdf = $this->pdf;
        $cx = $x + 2.25;
        $cy = $y + ($h - 15) / 2;
        $pdf->SetFillColor(...self::CHIP);
        $pdf->RoundedRect($cx, $cy, 38.25, 15, 3, '1111', 'F');
        $pdf->SetFillColor(...self::MERAH_IKON);
        $pdf->Rect($cx + 3.4, $cy + 3.35, 8.3, 8.3, 'F');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont($this->f['B'], '', 3.2);
        $pdf->Text($cx + 3.7, $cy + 5.6, 'PDF');
        $pdf->SetTextColor(0, 0, 0);
        $this->font('R', 8.5);
        $pdf->Text($cx + 14.5, $cy + 2.4, 'Fo…');
        $pdf->Link($cx, $cy, 38.25, 15, $url);
        $this->font('R');
    }

    // ------------------------------------------------------------------ util

    private function paragraf(float $y, string $html): float
    {
        $this->font('R');
        $this->pdf->writeHTMLCell(470, 0, 72, $y, '<div style="text-align:justify">'.$html.'</div>', 0, 1, false, true, 'J');

        return $this->pdf->GetY();
    }

    private function baris(float $x, float $y, string $teks): void
    {
        $this->pdf->Text($x, $y, $teks);
    }

    private function font(string $gaya, float $size = self::SIZE): void
    {
        $this->pdf->SetFont($this->f[$gaya], '', $size);
    }

    /** "Rp58.869.000 ,-" / "Rp 0,-" seperti template. */
    public static function rp(int $n): string
    {
        return $n === 0 ? 'Rp 0,-' : Rupiah::format($n).' ,-';
    }

    public static function nomorDuaBaris(string $nomor): string
    {
        return preg_match('~^(.*)(/\d{3,5})$~', $nomor, $m) ? $m[1]."\n".$m[2] : $nomor;
    }
}
