<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;

/** Agenda rutin bendahara dari config('bendahara.rutin'). */
class Rutin
{
    /**
     * @return array{pekanan: array, bulanan: array, harian: string[], libur: bool}
     */
    public static function hariIni(DateTimeInterface $t): array
    {
        $cfg = config('bendahara.rutin', []);
        $hari = (int) $t->format('N'); // 1 Senin … 7 Minggu

        return [
            'pekanan' => $cfg['pekanan'][$hari] ?? [],
            'bulanan' => self::bulananPada($t),
            'harian' => $hari <= 5 ? ($cfg['harian'] ?? []) : [],
            'libur' => $hari > 5,
        ];
    }

    /**
     * Agenda bulanan dalam $hari ke depan (tidak termasuk hari ini).
     *
     * @return array<int, array{tanggal: DateTimeImmutable, teks: string, rute: ?array}>
     */
    public static function segera(DateTimeInterface $t, int $hari = 5): array
    {
        $hasil = [];
        $d = DateTimeImmutable::createFromInterface($t)->setTime(0, 0);
        for ($i = 1; $i <= $hari; $i++) {
            $tgl = $d->modify("+{$i} day");
            foreach (self::bulananPada($tgl) as $item) {
                $hasil[] = ['tanggal' => $tgl] + $item + ['rute' => null];
            }
        }

        return $hasil;
    }

    /** Agenda bulanan yang jatuh pada tanggal ini (tanggal 29–31 digeser ke hari terakhir bulan pendek). */
    public static function bulananPada(DateTimeInterface $t): array
    {
        $tgl = (int) $t->format('j');
        $akhir = (int) $t->format('t');
        $hasil = [];
        foreach (config('bendahara.rutin.bulanan', []) as $hariKe => $items) {
            $jatuh = min((int) $hariKe, $akhir);
            if ($jatuh === $tgl) {
                array_push($hasil, ...$items);
            }
        }

        return $hasil;
    }
}
