<?php

namespace App\Support;

final class Terbilang
{
    private const SATUAN = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];

    /** 23564000 → "Dua Puluh Tiga Juta Lima Ratus Enam Puluh Empat Ribu Rupiah". */
    public static function rupiah(int $nilai): string
    {
        return trim(self::kata($nilai).' Rupiah');
    }

    public static function kata(int $nilai): string
    {
        if ($nilai === 0) {
            return 'Nol';
        }
        if ($nilai < 0) {
            return 'Minus '.self::kata(-$nilai);
        }

        return trim(preg_replace('/\s+/', ' ', self::rekursif($nilai)));
    }

    private static function rekursif(int $n): string
    {
        if ($n < 12) {
            return self::SATUAN[$n];
        }
        if ($n < 20) {
            return self::SATUAN[$n - 10].' Belas';
        }
        if ($n < 100) {
            return self::SATUAN[intdiv($n, 10)].' Puluh '.self::rekursif($n % 10);
        }
        if ($n < 200) {
            return 'Seratus '.self::rekursif($n - 100);
        }
        if ($n < 1000) {
            return self::SATUAN[intdiv($n, 100)].' Ratus '.self::rekursif($n % 100);
        }
        if ($n < 2000) {
            return 'Seribu '.self::rekursif($n - 1000);
        }
        if ($n < 1_000_000) {
            return self::rekursif(intdiv($n, 1000)).' Ribu '.self::rekursif($n % 1000);
        }
        if ($n < 1_000_000_000) {
            return self::rekursif(intdiv($n, 1_000_000)).' Juta '.self::rekursif($n % 1_000_000);
        }
        if ($n < 1_000_000_000_000) {
            return self::rekursif(intdiv($n, 1_000_000_000)).' Miliar '.self::rekursif($n % 1_000_000_000);
        }

        return self::rekursif(intdiv($n, 1_000_000_000_000)).' Triliun '.self::rekursif($n % 1_000_000_000_000);
    }
}
