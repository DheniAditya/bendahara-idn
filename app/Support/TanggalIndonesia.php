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

    /** "20/11/2026" untuk kolom tanggal di sheet. */
    public static function sheet(DateTimeInterface $t): string
    {
        return $t->format('d/m/Y');
    }
}
