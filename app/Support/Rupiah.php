<?php

namespace App\Support;

final class Rupiah
{
    /** 1234000 → "Rp1.234.000", -5000 → "-Rp5.000". */
    public static function format(int|float|null $nilai): string
    {
        $nilai = (int) round((float) $nilai);
        $teks = 'Rp'.number_format(abs($nilai), 0, ',', '.');

        return $nilai < 0 ? '-'.$teks : $teks;
    }

    /**
     * Ubah teks/angka nominal menjadi integer.
     * "Rp1.420.000" → 1420000, 1420000.0 → 1420000, "-Rp5.000" → -5000.
     */
    public static function parse(mixed $nilai): int
    {
        if (is_int($nilai)) {
            return $nilai;
        }
        if (is_float($nilai)) {
            return (int) round($nilai);
        }
        $teks = trim((string) $nilai);
        if ($teks === '') {
            return 0;
        }
        $negatif = str_starts_with($teks, '-') || str_starts_with($teks, '(');
        // Buang bagian desimal ",00" di akhir.
        $teks = preg_replace('/,\d{1,2}$/', '', $teks);
        $digit = preg_replace('/\D+/', '', $teks);
        if ($digit === '') {
            return 0;
        }

        return $negatif ? -(int) $digit : (int) $digit;
    }
}
