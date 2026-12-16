<?php

namespace App\Services\Pengajuan;

use App\Services\Google\SheetsService;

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
    /** Judul header kolom slot: "No Pengajuan III", "Nominal Pengajuan III", "Sisa III". */
    public static function judul(string $k, int $n): string
    {
        $akhir = $n === 1 ? '' : ' '.RkaTab::romawi($n);

        return ['no' => 'No Pengajuan', 'nom' => 'Nominal Pengajuan', 'sisa' => 'Sisa'][$k].$akhir;
    }

    /**
     * @return array{ok:bool, error:?string, pagu:int, terpakai:int, sisa:int, status:string,
     *               slot:?string, write_row:?int, cells:array<string,mixed>, keterangan:string}
     */
    public static function plan(RkaTab $tab, string $kode, ?int $targetRow, int $nominal, string $nomor): array
    {
        $rows = $tab->rowsForKode($kode);
        $hasil = ['ok' => false, 'error' => null, 'pagu' => 0, 'terpakai' => 0, 'sisa' => 0, 'status' => 'non_rka',
            'slot' => null, 'write_row' => null, 'cells' => [], 'kolom_minimal' => null, 'keterangan' => ''];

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
        $terpakai = array_sum(array_column($scope, 'terpakai'));
        $sisa = $pagu - $terpakai - $nominal;

        $hasil['pagu'] = $pagu;
        $hasil['terpakai'] = $terpakai;
        $hasil['sisa'] = $sisa;
        $hasil['status'] = $sisa < 0 ? 'melebihi' : 'sesuai';

        if (! $tab->isWritable()) {
            $hasil['error'] = "Tab {$tab->title} tidak punya kolom No Pengajuan, jadi tidak bisa ditulisi.";

            return $hasil;
        }

        // Cari slot kosong: slot I, II, III, ... tiap baris, sesuai urutan di atas.
        $pilih = null;
        foreach ($urutan as $r) {
            foreach (array_keys($tab->slots) as $n) {
                if ($tab->slotLengkap($n) && ($r['slots'][$n]['no'] ?? '') === '' && ($r['slots'][$n]['nom'] ?? 0) === 0) {
                    $pilih = [$r, $n];
                    break 2;
                }
            }
        }

        $header = [];
        $kolomBaru = null;
        $slots = $tab->slots; // salinan: tab di-cache, jangan diubah
        if ($pilih) {
            [$row, $n] = $pilih;
            // Slot yang judulnya baru sebagian: lengkapi judul kolomnya.
            foreach ($tab->slotTanpaJudul[$n] ?? [] as $k => $kol) {
                $header[SheetsService::columnLetter($kol).$tab->headerRow] = self::judul($k, $n);
            }
        } else {
            // Semua slot kode ini penuh: buat kolom slot baru (No / Nominal / Sisa) di kanan kolom terakhir.
            $n = max(array_keys($slots) ?: [0]) + 1;
            $awal = $tab->lastCol + 1;
            $slots[$n] = ['no' => $awal, 'nom' => $awal + 1, 'sisa' => $awal + 2];
            foreach (['no', 'nom', 'sisa'] as $k) {
                $header[SheetsService::columnLetter($slots[$n][$k]).$tab->headerRow] = self::judul($k, $n);
            }
            $kolomBaru = $awal + 3;
            $row = $urutan[0];
        }

        $r = $row['row'];
        $J = $tab->letter('jumlah');
        $kol = fn (int $slot, string $k) => SheetsService::columnLetter($slots[$slot][$k]);

        // Ekspresi pagu
        $rowNums = array_column($scope, 'row');
        if (count($rowNums) === 1) {
            $paguExpr = "{$J}{$rowNums[0]}";
        } elseif (max($rowNums) - min($rowNums) + 1 === count($rowNums)) {
            $paguExpr = 'SUM('.$J.min($rowNums).':'.$J.max($rowNums).')';
        } else {
            $paguExpr = implode('+', array_map(fn ($x) => "{$J}{$x}", $rowNums));
        }

        // Sel nominal yang sudah terisi di lingkup ini
        $terisi = [];
        foreach ($scope as $s) {
            foreach ($s['slots'] as $m => $v) {
                if (($v['no'] !== '' || $v['nom'] !== 0) && isset($slots[$m]['nom'])) {
                    $terisi[] = $kol($m, 'nom').$s['row'];
                }
            }
        }

        $noCell = $kol($n, 'no').$r;
        $nomCell = $kol($n, 'nom').$r;
        $sisaCell = $kol($n, 'sisa').$r;
        $sebelum = $n - 1;
        $sebelumTerisi = $sebelum >= 1 && (($row['slots'][$sebelum]['no'] ?? '') !== '' || ($row['slots'][$sebelum]['nom'] ?? 0) !== 0);

        if (! $terisi) {
            $rumus = "={$paguExpr}-{$nomCell}";
        } elseif (count($rowNums) === 1 && $sebelumTerisi && isset($slots[$sebelum]['sisa'])) {
            // Pola baku satu baris: Sisa slot ini = Sisa slot sebelumnya - Nominal slot ini
            $rumus = '='.$kol($sebelum, 'sisa')."{$r}-{$nomCell}";
        } else {
            $rumus = "={$paguExpr}-".implode('-', $terisi)."-{$nomCell}";
        }

        $slot = RkaTab::romawi($n);
        $hasil['ok'] = true;
        $hasil['slot'] = $slot;
        $hasil['write_row'] = $r;
        $hasil['cells'] = $header + [
            $noCell => $nomor,
            $nomCell => $nominal,
            $sisaCell => $rumus,
        ];
        $hasil['kolom_minimal'] = $kolomBaru;
        $hasil['keterangan'] = "Tab {$tab->title}, baris {$r}, slot {$slot}"
            .($kolomBaru ? ' (kolom baru dibuat di kanan karena slot sebelumnya penuh)' : '');

        return $hasil;
    }
}
