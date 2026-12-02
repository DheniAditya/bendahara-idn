<?php

namespace App\Services\Pdf;

use Smalot\PdfParser\Element\ElementArray;
use Smalot\PdfParser\Element\ElementXRef;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use Smalot\PdfParser\PDFObject;
use Throwable;

/**
 * Anotasi teks (FreeText) di PDF, mis. "Nominal Yang disetujui" yang diketik SDM dengan Preview/Acrobat.
 * FPDI tidak ikut menyalin anotasi, jadi teks ini dibaca lalu ditulis ulang di atas halaman hasil.
 */
class PdfAnnotations
{
    /**
     * @return array<int, array<int, array{text:string, x1:float, y1:float, x2:float, y2:float, size:float}>>
     *         nomor halaman (mulai 1) => daftar anotasi; koordinat PDF (kiri-bawah)
     */
    public static function freeText(string $path): array
    {
        try {
            $pages = (new Parser())->parseFile($path)->getPages();
        } catch (Throwable) {
            return [];
        }
        $hasil = [];
        foreach ($pages as $i => $page) {
            foreach (self::annots($page) as $a) {
                $d = $a->getHeader()->getDetails();
                if (($d['Subtype'] ?? null) !== 'FreeText' || ((int) ($d['F'] ?? 0) & 2)) {
                    continue; // bukan teks, atau tersembunyi
                }
                $teks = (string) ($d['Contents'] ?? '');
                if (str_starts_with($teks, "\xFE\xFF")) {
                    $teks = mb_convert_encoding(substr($teks, 2), 'UTF-8', 'UTF-16BE');
                }
                $teks = trim($teks);
                $r = array_map('floatval', array_values((array) ($d['Rect'] ?? [])));
                if ($teks === '' || count($r) !== 4) {
                    continue;
                }
                $size = preg_match('/([\d.]+)\s+Tf/', (string) ($d['DA'] ?? ''), $m) ? (float) $m[1] : 10.0;
                $hasil[$i + 1][] = [
                    'text' => preg_replace('/\s+/u', ' ', $teks),
                    'x1' => min($r[0], $r[2]), 'y1' => min($r[1], $r[3]),
                    'x2' => max($r[0], $r[2]), 'y2' => max($r[1], $r[3]),
                    'size' => $size,
                ];
            }
        }

        return $hasil;
    }

    /** Tulis ulang anotasi satu halaman ke TCPDF (satuan pt, tinggi halaman $h). */
    public static function gambar(\TCPDF $pdf, array $annots, float $h): void
    {
        foreach ($annots as $a) {
            $tinggi = $a['y2'] - $a['y1'];
            // Ukuran di DA sering 12 padahal tampilannya mengikuti kotak: batasi oleh tinggi dan lebar kotak.
            $pdf->SetFont('helvetica', '', 10);
            $lebar10 = max(1.0, $pdf->GetStringWidth($a['text']));
            $muat = 10 * ($a['x2'] - $a['x1'] - 3) / $lebar10;
            $size = max(5.0, min($a['size'], $tinggi * 0.62, $muat));
            $pdf->SetFont('helvetica', '', $size);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->Text($a['x1'] + 1.5, $h - ($a['y1'] + $a['y2']) / 2 - $size * 0.5, $a['text'],
                false, false, true, 0, 0, '', false, '', 0, false, 'T', 'M');
        }
    }

    /** @return PDFObject[] */
    private static function annots(Page $page): array
    {
        $a = $page->get('Annots');
        if ($a instanceof ElementArray) {
            $isi = $a->getContent();
        } elseif ($a instanceof PDFObject) {
            $isi = $a->getHeader()->getElements();
        } else {
            return [];
        }
        $hasil = [];
        foreach ((array) $isi as $el) {
            if ($el instanceof ElementXRef) {
                $el = $el->getObject();
            }
            if ($el instanceof PDFObject) {
                $hasil[] = $el;
            }
        }

        return $hasil;
    }
}
