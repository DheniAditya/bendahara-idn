<?php

namespace App\Services\Reimburse;

use App\Services\Pdf\Fpdi;
use App\Services\Pdf\PdfAttachments;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Mengambil teks kuitansi / nota / LPJ lalu mengurainya (NotaParser).
 * PDF berisi teks dibaca langsung; foto dan halaman hasil scan dibaca lewat fungsi OCR yang diberikan
 * (OCR Google Drive di aplikasi, tiruan di uji).
 */
class NotaReader
{
    /** Halaman dengan huruf lebih sedikit dari ini dianggap gambar / scan. */
    private const MIN_HURUF = 80;

    private const MAKS_OCR = 8;

    /** Pola total, dari yang paling dipercaya. */
    private const POLA = [
        '/total\s+pembayaran\s*:?\s*(?:rp\.?|idr)?\s*([\d.,]+)/iu',
        '/total\s+(?:bayar|tagihan|belanja|harga)\s*:?\s*(?:rp\.?|idr)?\s*([\d.,]+)/iu',
        '/grand\s*total\s*:?\s*(?:rp\.?|idr)?\s*([\d.,]+)/iu',
        '/(?<!sub)(?<!sub )\btotal\b\s*:?\s*(?:rp\.?|idr)\s*([\d.,]+)/iu',
        '/(?<!sub)(?<!sub )\btotal\b\s*:?\s*(\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{2})?)/iu',
        '/\bjumlah\b\s*:?\s*(?:rp\.?|idr)\s*([\d.,]+)/iu',
    ];

    /**
     * @param  null|callable(string $path, string $mime): string  $ocr
     * @return array hasil NotaParser::urai() + ['terbaca' => bool, 'galat' => ?string]
     */
    public static function baca(string $path, ?callable $ocr = null): array
    {
        $galat = null;
        $halaman = [];
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        try {
            $halaman = $ext === 'pdf' ? self::teksPdf($path, $ocr, $galat)
                : ($ocr ? [$ocr($path, $ext === 'png' ? 'image/png' : 'image/jpeg')] : []);
        } catch (Throwable $e) {
            $galat = $e->getMessage();
        }
        $r = NotaParser::urai($halaman);

        return $r + ['terbaca' => $r['total'] > 0, 'galat' => $galat];
    }

    /** @return string[] teks per halaman */
    private static function teksPdf(string $path, ?callable $ocr, ?string &$galat): array
    {
        $teks = [];
        try {
            foreach ((new Parser())->parseFile($path)->getPages() as $p) {
                try {
                    $teks[] = (string) $p->getText();
                } catch (Throwable) {
                    $teks[] = '';
                }
            }
        } catch (Throwable $e) {
            // PDF tidak bisa diurai pembaca teks: coba OCR seluruh file.
            return $ocr ? [$ocr($path, 'application/pdf')] : throw $e;
        }
        // Halaman lampiran LPJ hanya berisi foto bukti dari baris yang sudah ada di tabelnya.
        if (! $ocr || NotaParser::adalahLpj(implode("\n", $teks))) {
            return $teks;
        }

        $sisa = self::MAKS_OCR;
        foreach ($teks as $i => $t) {
            if (preg_match_all('/[\p{L}\d]/u', $t) >= self::MIN_HURUF || $sisa-- <= 0) {
                continue;
            }
            $tmp = tempnam(sys_get_temp_dir(), 'nota').'.pdf';
            try {
                self::satuHalaman($path, $i + 1, $tmp);
                $teks[$i] = $ocr($tmp, 'application/pdf');
            } catch (Throwable $e) {
                $galat = $e->getMessage();
            } finally {
                @unlink($tmp);
                @unlink(substr($tmp, 0, -4));
            }
        }

        return $teks;
    }

    private static function satuHalaman(string $path, int $no, string $tujuan): void
    {
        $pdf = new Fpdi('P', 'pt');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false);
        $pdf->setSourceFile(PdfAttachments::bisaDiimpor($path));
        $tpl = $pdf->importPage($no);
        $u = $pdf->getTemplateSize($tpl);
        $pdf->AddPage($u['orientation'], [$u['width'], $u['height']]);
        $pdf->useTemplate($tpl, 0, 0, $u['width'], $u['height']);
        file_put_contents($tujuan, $pdf->Output('', 'S'));
    }

    /** @return array{total:int, sumber:string}|null */
    public static function cariTotal(string $teks): ?array
    {
        foreach (self::POLA as $pola) {
            if (preg_match_all($pola, $teks, $m, PREG_SET_ORDER)) {
                // Ambil kemunculan terakhir (biasanya baris total paling bawah) yang nilainya masuk akal.
                foreach (array_reverse($m) as $hit) {
                    $n = self::angka($hit[1]);
                    if ($n >= 100) {
                        return ['total' => $n, 'sumber' => trim(preg_replace('/\s+/', ' ', $hit[0]))];
                    }
                }
            }
        }

        return null;
    }

    /** "1.250.000" / "1,250,000.00" / "170.000,00" → 1250000 */
    public static function angka(string $s): int
    {
        $s = trim($s, " .,\t");
        $s = preg_replace('/[.,]\d{2}$/', '', $s);

        return (int) preg_replace('/\D/', '', $s);
    }
}
