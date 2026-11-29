<?php

namespace App\Services\Pengajuan;

/**
 * Menghitung Pagu / Total Terpakai / Sisa dan sel yang harus ditulis di RKA.
 *
 * Patokannya KODE RKA, bukan baris: satu kode bisa punya beberapa baris rincian.
 * - Pagu      = jumlah kolom Jumlah semua baris kode itu.
 * - Terpakai  = semua nominal pengajuan sebelumnya pada kode itu (semua baris & slot).
 * - $targetRow hanya menentukan baris tempat nomor/nominal ditulis
 *   (null = baris pertama kode yang slotnya masih kosong).
 */
class RkaCalculator
{
    /**
     * @return array{ok:bool, error:?string, pagu:int, terpakai:int, sisa:int, status:string,
     *               slot:?string, write_row:?int, cells:array<string,mixed>, keterangan:string}
     */
    public static function plan(RkaTab $tab, string $kode, ?int $targetRow, int $nominal, string $nomor): array
    {
        $rows = $tab->rowsForKode($kode);
        $hasil = ['ok' => false, 'error' => null, 'pagu' => 0, 'terpakai' => 0, 'sisa' => 0, 'status' => 'non_rka',
            'slot' => null, 'write_row' => null, 'cells' => [], 'keterangan' => ''];

        if (! $rows) {
            $hasil['error'] = "Kode {$kode} tidak ditemukan di tab {$tab->title}.";

            return $hasil;
        }

        $scope = $rows;
        // Urutan pencarian slot: baris pilihan dulu, lalu baris lain kode yang sama.
        $urutan = $rows;
        if ($targetRow !== null) {
            $dipilih = array_values(array_filter($rows, fn ($r) => $r['row'] === $targetRow));
            if (! $dipilih) {
                $hasil['error'] = "Baris {$targetRow} bukan milik kode {$kode} di tab {$tab->title}.";

                return $hasil;
            }
            $urutan = array_merge($dipilih, array_values(array_filter($rows, fn ($r) => $r['row'] !== $targetRow)));
        }

        $pagu = array_sum(array_column($scope, 'jumlah'));
        $terpakai = 0;
        foreach ($scope as $r) {
            $terpakai += $r['nom1'] + $r['nom2'];
        }
        $sisa = $pagu - $terpakai - $nominal;

        $hasil['pagu'] = $pagu;
        $hasil['terpakai'] = $terpakai;
        $hasil['sisa'] = $sisa;
        $hasil['status'] = $sisa < 0 ? 'melebihi' : 'sesuai';

        if (! $tab->isWritable()) {
            $hasil['error'] = "Tab {$tab->title} tidak punya kolom No Pengajuan, jadi tidak bisa ditulisi.";

            return $hasil;
        }

        // Cari slot kosong: slot I lalu slot II tiap baris, sesuai urutan di atas.
        $pilih = null;
        foreach ($urutan as $r) {
            if ($r['no1'] === '' && $r['nom1'] === 0) {
                $pilih = [$r, 'I'];
                break;
            }
            if ($tab->hasSlot2() && $r['no2'] === '' && $r['nom2'] === 0) {
                $pilih = [$r, 'II'];
                break;
            }
        }
        if (! $pilih) {
            $hasil['error'] = "Semua slot pengajuan pada kode {$kode} sudah terisi. RKA tidak ditulis.";

            return $hasil;
        }

        [$row, $slot] = $pilih;
        $r = $row['row'];
        $J = $tab->letter('jumlah');
        $P = $tab->letter('nom1');
        $Q = $tab->letter('sisa1');

        // Ekspresi pagu
        $rowNums = array_column($scope, 'row');
        if (count($rowNums) === 1) {
            $paguExpr = "{$J}{$rowNums[0]}";
        } elseif (max($rowNums) - min($rowNums) + 1 === count($rowNums)) {
            $paguExpr = 'SUM('.$J.min($rowNums).':'.$J.max($rowNums).')';
        } else {
            $paguExpr = implode('+', array_map(fn ($n) => "{$J}{$n}", $rowNums));
        }

        // Sel nominal yang sudah terisi di lingkup ini
        $terisi = [];
        foreach ($scope as $s) {
            if ($s['no1'] !== '' || $s['nom1'] !== 0) {
                $terisi[] = $P.$s['row'];
            }
            if ($tab->hasSlot2() && ($s['no2'] !== '' || $s['nom2'] !== 0)) {
                $terisi[] = $tab->letter('nom2').$s['row'];
            }
        }

        if ($slot === 'I') {
            $noCol = $tab->letter('no1');
            $nomCell = $P.$r;
            $sisaCol = $Q;
        } else {
            $noCol = $tab->letter('no2');
            $nomCell = $tab->letter('nom2').$r;
            $sisaCol = $tab->letter('sisa2');
        }

        if (! $terisi) {
            $rumus = "={$paguExpr}-{$nomCell}";
        } elseif ($slot === 'II' && $terisi === [$P.$r] && count($rowNums) === 1) {
            // Pola baku: Sisa II = Sisa I - Nominal II
            $rumus = "={$Q}{$r}-{$nomCell}";
        } else {
            $rumus = "={$paguExpr}-".implode('-', $terisi)."-{$nomCell}";
        }

        $hasil['ok'] = true;
        $hasil['slot'] = $slot;
        $hasil['write_row'] = $r;
        $hasil['cells'] = [
            "{$noCol}{$r}" => $nomor,
            $nomCell => $nominal,
            "{$sisaCol}{$r}" => $rumus,
        ];
        $hasil['keterangan'] = "Tab {$tab->title}, baris {$r}, slot {$slot}";

        return $hasil;
    }
}
