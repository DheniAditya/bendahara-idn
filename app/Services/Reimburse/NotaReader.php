<?php

namespace App\Services\Reimburse;

use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Membaca total dari kuitansi / nota / LPJ berbentuk PDF (teks, bukan hasil scan).
 * Nota Shopee: yang dipakai "Total Pembayaran" (sudah termasuk ongkir, biaya layanan, diskon), bukan Subtotal.
 */
class NotaReader
{
    /** Pola total, dari yang paling dipercaya. */
    private const POLA = [
        '/total\s+pembayaran\s*:?\s*(?:rp\.?|idr)?\s*([\d.,]+)/iu',
        '/total\s+(?:bayar|tagihan|belanja|harga)\s*:?\s*(?:rp\.?|idr)?\s*([\d.,]+)/iu',
        '/grand\s*total\s*:?\s*(?:rp\.?|idr)?\s*([\d.,]+)/iu',
        '/\btotal\b\s*:?\s*(?:rp\.?|idr)\s*([\d.,]+)/iu',
        '/\bjumlah\b\s*:?\s*(?:rp\.?|idr)\s*([\d.,]+)/iu',
    ];

    /**
     * @return array{total:?int, sumber:?string, teks:bool} total terbaca, frasa sumbernya, dan apakah PDF berisi teks
     */
    public static function baca(string $path): array
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') {
            return ['total' => null, 'sumber' => null, 'teks' => false];
        }
        try {
            $teks = (new Parser())->parseFile($path)->getText();
        } catch (Throwable) {
            return ['total' => null, 'sumber' => null, 'teks' => false];
        }
        $teks = preg_replace('/[ \t\x{00A0}]+/u', ' ', $teks);
        if (mb_strlen(trim($teks)) < 10) {
            return ['total' => null, 'sumber' => null, 'teks' => false];
        }

        foreach (self::POLA as $pola) {
            if (preg_match_all($pola, $teks, $m, PREG_SET_ORDER)) {
                // Ambil kemunculan terakhir (biasanya baris total paling bawah) yang nilainya masuk akal.
                foreach (array_reverse($m) as $hit) {
                    $n = self::angka($hit[1]);
                    if ($n >= 100) {
                        return ['total' => $n, 'sumber' => trim(preg_replace('/\s+/', ' ', $hit[0])), 'teks' => true];
                    }
                }
            }
        }

        return ['total' => null, 'sumber' => null, 'teks' => true];
    }

    /** "1.250.000" / "1,250,000.00" / "170.000,00" → 1250000 */
    public static function angka(string $s): int
    {
        $s = trim($s, " .,\t");
        $s = preg_replace('/[.,]\d{2}$/', '', $s);

        return (int) preg_replace('/\D/', '', $s);
    }
}
