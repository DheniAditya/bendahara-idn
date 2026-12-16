<?php

namespace App\Services\Pdf;

use App\Models\Pengajuan;
use App\Support\Lampiran;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Tcpdf\Fpdi;
use Throwable;

/** Menggabungkan lampiran (PDF / gambar) di belakang dokumen; lampiran berupa link didaftar di satu halaman. */
class PdfAttachments
{
    /** @return string[] peringatan */
    public static function append(Fpdi $pdf, Pengajuan $p): array
    {
        $warnings = [];
        $links = array_values(array_filter($p->lampiran_files ?? [], fn ($f) => Lampiran::adalahLink($f)));
        if ($links) {
            self::halamanLink($pdf, $p, $links);
        }
        foreach ($p->lampiran_files ?? [] as $f) {
            if (Lampiran::adalahLink($f) || empty($f['path'])) {
                continue;
            }
            $path = Storage::disk('local')->path($f['path']);
            if (! is_file($path)) {
                continue;
            }
            $nama = $f['name'] ?? basename($path);
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            try {
                if ($ext === 'pdf') {
                    self::importAll($pdf, $path);
                } elseif (in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
                    [$iw, $ih] = getimagesize($path);
                    $pdf->AddPage($iw > $ih ? 'L' : 'P', 'A4');
                    $m = 28;
                    $pdf->Image($path, $m, $m, $pdf->getPageWidth() - 2 * $m, $pdf->getPageHeight() - 2 * $m,
                        '', '', '', true, 300, '', false, false, 0, 'CM');
                }
            } catch (Throwable $e) {
                $warnings[] = "Lampiran \"{$nama}\" tidak bisa digabung ({$e->getMessage()}). "
                    .'Coba simpan ulang PDF-nya (Print → Save as PDF) atau unggah sebagai gambar.';
            }
        }

        return $warnings;
    }

    /**
     * Halaman "Lampiran (Link)": daftar link bernomor yang bisa diklik, dengan alamat lengkapnya
     * (supaya tetap terbaca bila dicetak).
     *
     * @param  array<int, array{url:string, name:string}>  $links
     */
    public static function halamanLink(Fpdi $pdf, Pengajuan $p, array $links): void
    {
        $f = PdfFonts::register($pdf);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->AddPage('P', 'A4');
        $m = 50;
        $lebar = $pdf->getPageWidth() - 2 * $m;
        $pdf->SetMargins($m, $m, $m);
        $pdf->SetAutoPageBreak(true, $m);
        $pdf->SetXY($m, $m);

        $pdf->SetTextColor(11, 34, 70);
        $pdf->SetFont($f['B'], '', 15);
        $pdf->Cell($lebar, 20, 'Lampiran (Link)', 0, 1);
        $pdf->SetFont($f['R'], '', 10);
        $pdf->SetTextColor(90, 100, 115);
        $sub = trim(($p->nomor ? $p->nomor.' · ' : '').$p->digunakan_untuk);
        $pdf->MultiCell($lebar, 14, $sub, 0, 'L');
        $pdf->Ln(10);

        foreach ($links as $i => $l) {
            $pdf->SetTextColor(30, 41, 59);
            $pdf->SetFont($f['B'], '', 11);
            $pdf->MultiCell($lebar, 15, ($i + 1).'. '.$l['name'], 0, 'L');
            $pdf->SetFont($f['R'], 'U', 10);
            $pdf->SetTextColor(11, 107, 211);
            $pdf->SetX($m + 14);
            $pdf->Write(14, $l['url'], $l['url']);
            $pdf->Ln(22);
        }
        $pdf->SetTextColor(0, 0, 0);
        // Kembalikan pengaturan halaman seperti semula untuk lampiran berikutnya.
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);
    }

    /**
     * Salin semua halaman PDF apa adanya; mengembalikan jumlah halaman.
     * PDF 1.5+ (xref terkompresi) dinormalkan dulu supaya bisa dibuka parser gratis FPDI,
     * dan anotasi teks (FreeText) ditulis ulang karena FPDI tidak menyalin anotasi.
     */
    public static function importAll(Fpdi $pdf, string $path, ?callable $onPage = null): int
    {
        $annots = PdfAnnotations::freeText($path);
        $n = $pdf->setSourceFile(self::bisaDiimpor($path));
        for ($i = 1; $i <= $n; $i++) {
            $tpl = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tpl, 0, 0, $size['width'], $size['height']);
            if (! empty($annots[$i])) {
                PdfAnnotations::gambar($pdf, $annots[$i], $size['height']);
            }
            if ($onPage) {
                $onPage($i, $size['width'], $size['height']);
            }
        }

        return $n;
    }

    /** Path PDF yang bisa dibuka FPDI (salinan ber-xref klasik bila perlu). */
    public static function bisaDiimpor(string $path): string
    {
        if (! PdfNormalizer::perlu($path)) {
            return $path;
        }
        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bendahara-normal-'.md5_file($path).'.pdf';
        if (! is_file($tmp)) {
            PdfNormalizer::normalkan($path, $tmp);
        }

        return $tmp;
    }
}
