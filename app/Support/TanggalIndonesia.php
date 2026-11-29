<?php

namespace App\Support;

use DateTimeInterface;

final class TanggalIndonesia
{
    public const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    public const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public const BULAN_ROMAWI = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public static function bulan(int $bulan): string
    {
        return self::BULAN[$bulan];
    }

    /** "20 November 2026" */
    public static function panjang(DateTimeInterface $t): string
    {
        return (int) $t->format('j').' '.self::BULAN[(int) $t->format('n')].' '.$t->format('Y');
    }

    /** "Jumat, 20 November 2026" */
    public static function denganHari(DateTimeInterface $t): string
    {
        return self::HARI[(int) $t->format('w')].', '.self::panjang($t);
    }

    /**
     * Baca tanggal dari teks form: "Rabu, 25 November 2026", "Wednesday, 04 November 2026",
     * "06-Nov-26", "25/11/2026". Mengembalikan null bila tidak terbaca.
     */
    public static function parse(string $s): ?\DateTimeImmutable
    {
        $s = mb_strtolower(trim($s));
        if ($s === '') {
            return null;
        }
        $bulan = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7,
            'agu' => 8, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];
        $buat = function (int $d, int $m, int $y) {
            if ($y < 100) {
                $y += 2000;
            }

            return checkdate($m, $d, $y) ? new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $m, $d)) : null;
        };
        if (preg_match('/(\d{1,2})[\s\-\.]+([a-z]{3})[a-z]*[\s\-\.,]+(\d{2,4})/u', $s, $m) && isset($bulan[$m[2]])) {
            return $buat((int) $m[1], $bulan[$m[2]], (int) $m[3]);
        }
        if (preg_match('/(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{2,4})/', $s, $m)) {
            return $buat((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        return null;
    }

    /** "20/11/2026" untuk kolom tanggal di sheet. */
    public static function sheet(DateTimeInterface $t): string
    {
        return $t->format('d/m/Y');
    }
}
