<?php

namespace App\Services\Pdf;

use App\Models\Pengajuan;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Tcpdf\Fpdi;
use Throwable;

/** Menggabungkan lampiran (PDF / gambar) di belakang dokumen. */
class PdfAttachments
{
    /** @return string[] peringatan */
    public static function append(Fpdi $pdf, Pengajuan $p): array
    {
        $warnings = [];
        foreach ($p->lampiran_files ?? [] as $f) {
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
