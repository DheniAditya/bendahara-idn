<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Tanggal Hijriah untuk surat ("16 Jumadil Akhir 1448 H").
 *
 * Kalender dasar: Umm al-Qura (ekstensi intl) bila ada, selain itu kalender tabular.
 * Indonesia (Kemenag) bisa berbeda ±1 hari, jadi hasilnya digeser supaya tanggal
 * ACUAN (config bendahara.hijriah.acuan) tepat. Perbarui acuan tiap awal bulan Hijriah
 * bila perlu; tanggal Hijriah juga bisa diedit di form surat.
 */
final class Hijriah
{
    public const BULAN = [1 => 'Muharram', 'Safar', 'Rabiul Awal', 'Rabiul Akhir', 'Jumadil Awal', 'Jumadil Akhir',
        'Rajab', "Sya'ban", 'Ramadhan', 'Syawal', "Dzulqa'dah", 'Dzulhijjah'];

    /** "16 Jumadil Akhir 1448 H" */
    public static function format(DateTimeInterface $t, ?array $acuan = null): string
    {
        [$d, $m, $y] = self::konversi($t, $acuan);

        return $d.' '.self::BULAN[$m].' '.$y.' H';
    }

    /** @return array{0:int,1:int,2:int} [hari, bulan, tahun] Hijriah */
    public static function konversi(DateTimeInterface $t, ?array $acuan = null): array
    {
        $geser = self::geser($acuan ?? (function_exists('config') ? config('bendahara.hijriah.acuan') : null));

        return self::dasar(self::tanggal($t)->modify(($geser >= 0 ? '+' : '').$geser.' day'));
    }

    /**
     * Pergeseran hari supaya kalender dasar cocok dengan acuan.
     *
     * @param  array{masehi:string, hijriah:array{0:int,1:int,2:int}}|null  $acuan
     */
    public static function geser(?array $acuan): int
    {
        if (! $acuan) {
            return 0;
        }
        $m = new DateTimeImmutable($acuan['masehi'].' 12:00', new DateTimeZone('UTC'));
        foreach ([0, -1, 1, -2, 2] as $g) {
            if (self::dasar($m->modify(($g >= 0 ? '+' : '').$g.' day')) === array_map('intval', $acuan['hijriah'])) {
                return $g;
            }
        }

        return 0;
    }

    /** Kalender dasar tanpa geser. */
    public static function dasar(DateTimeInterface $t, bool $pakaiIntl = true): array
    {
        $t = self::tanggal($t);
        if ($pakaiIntl && class_exists(\IntlDateFormatter::class)) {
            $f = new \IntlDateFormatter('en_US@calendar=islamic-umalqura', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE,
                'UTC', \IntlDateFormatter::TRADITIONAL, 'd|M|y');
            $hasil = $f->format($t);
            if (is_string($hasil) && substr_count($hasil, '|') === 2) {
                return array_map('intval', explode('|', $hasil));
            }
        }

        return self::tabular($t);
    }

    /** Kalender Hijriah tabular (aritmetik). */
    public static function tabular(DateTimeInterface $t): array
    {
        $y = (int) $t->format('Y');
        $m = (int) $t->format('n');
        $d = (int) $t->format('j');
        // Julian Day Number (Gregorian)
        $a = intdiv(14 - $m, 12);
        $yy = $y + 4800 - $a;
        $mm = $m + 12 * $a - 3;
        $jd = $d + intdiv(153 * $mm + 2, 5) + 365 * $yy + intdiv($yy, 4) - intdiv($yy, 100) + intdiv($yy, 400) - 32045;

        $l = $jd - 1948440 + 10632;
        $n = intdiv($l - 1, 10631);
        $l = $l - 10631 * $n + 354;
        $j = intdiv(10985 - $l, 5316) * intdiv(50 * $l, 17719) + intdiv($l, 5670) * intdiv(43 * $l, 15238);
        $l = $l - intdiv(30 - $j, 15) * intdiv(17719 * $j, 50) - intdiv($j, 16) * intdiv(15238 * $j, 43) + 29;
        $bulan = intdiv(24 * $l, 709);
        $hari = $l - intdiv(709 * $bulan, 24);
        $tahun = 30 * $n + $j - 30;

        return [$hari, $bulan, $tahun];
    }

    private static function tanggal(DateTimeInterface $t): DateTimeImmutable
    {
        return new DateTimeImmutable($t->format('Y-m-d').' 12:00', new DateTimeZone('UTC'));
    }
}
