<?php

namespace App\Services\Pengajuan;

use App\Support\Rupiah;

/**
 * Logika murni sheet "Nomor Pengajuan": nomor berikutnya, baris tujuan,
 * nomor ganda, dan kemungkinan pengajuan ganda.
 * Kolom: A Tanggal · B Nomor · C Perihal · D Pengaju (rumus) · E Rekening · F Nominal · G Sumber · H LPJ
 */
class NomorPengajuanCalculator
{
    /**
     * @param  array<int, array<int, mixed>>  $values  hasil get A1:H (FORMATTED_VALUE), index 0 = baris 1
     * @return array{nomor:string, row:int, nomor_terakhir:?string, nomor_ganda:string[], duplikat:array<int,array{row:int,nomor:string}>, perihal_sama:array<int,array{row:int,nomor:string}>}
     */
    public static function analyze(array $values, string $perihal, string $rekeningNomor, int $nominal, string $prefixDefault): array
    {
        $max = 0;
        $prefix = $prefixDefault;
        $nomorTerakhir = null;
        $hitung = [];
        $lastFilled = 1; // baris header
        $duplikat = [];
        $perihalSama = [];

        $perihalNorm = self::norm($perihal);
        $rekDigits = preg_replace('/\D+/', '', preg_replace('/^\(\d+\)\s*/', '', $rekeningNomor));

        foreach ($values as $i => $r) {
            $row = $i + 1;
            $b = trim((string) ($r[1] ?? ''));
            $c = trim((string) ($r[2] ?? ''));
            if ($c !== '') {
                $lastFilled = $row;
            }
            if (preg_match('~^(.*/)(\d{3,5})$~', $b, $m)) {
                $n = (int) $m[2];
                $hitung[$b] = ($hitung[$b] ?? 0) + 1;
                if ($n > $max) {
                    $max = $n;
                    $prefix = $m[1];
                    $nomorTerakhir = $b;
                }
            }
            if ($row > 1 && $c !== '' && self::norm($c) === $perihalNorm) {
                $perihalSama[] = ['row' => $row, 'nomor' => $b];
                $e = (string) ($r[4] ?? '');
                $f = $r[5] ?? '';
                $eDigits = preg_replace('/\D+/', '', $e);
                $samaRek = $rekDigits !== '' && str_contains($eDigits, $rekDigits);
                if ($samaRek && Rupiah::parse($f) === $nominal) {
                    $duplikat[] = ['row' => $row, 'nomor' => $b];
                }
            }
        }

        return [
            'nomor' => $prefix.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT),
            'row' => $lastFilled + 1,
            'nomor_terakhir' => $nomorTerakhir,
            'nomor_ganda' => array_keys(array_filter($hitung, fn ($n) => $n > 1)),
            'duplikat' => $duplikat,
            'perihal_sama' => $perihalSama,
        ];
    }

    public static function norm(string $s): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($s)));
    }
}
