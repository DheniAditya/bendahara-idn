<?php

namespace App\Services\Pengajuan;

use App\Models\Pengajuan;
use App\Support\Rupiah;
use App\Support\TanggalIndonesia;
use RuntimeException;

/**
 * Alur "proses pengajuan":
 * 1. Nomor baru = max(kolom B)+1, baris = setelah baris terakhir yang Perihal-nya terisi.
 * 2. Tulis sheet Nomor Pengajuan (A:C dan E:G).
 * 3. Hitung & tulis RKA (kecuali Non RKA).
 * 4. Simpan hasil ke database; PDF dibuat terpisah.
 */
class PengajuanProcessor
{
    public function __construct(
        private NomorPengajuanRepository $nomor,
        private RkaRepository $rka,
    ) {
    }

    /** Rencana tanpa menulis apa pun (untuk ditampilkan sebelum tombol Proses). */
    public function plan(Pengajuan $p): array
    {
        $plan = ['nomor' => null, 'rka' => null, 'warnings' => []];

        if ($p->processed_sheet_at) {
            $plan['nomor'] = ['nomor' => $p->nomor, 'row' => $p->sheet_row, 'duplikat' => [], 'nomor_ganda' => [], 'nomor_terakhir' => null];
        } else {
            $plan['nomor'] = $this->nomor->analyze($p->digunakan_untuk, $p->rekening_nomor, $p->total);
            foreach ($plan['nomor']['duplikat'] as $d) {
                $plan['warnings'][] = "Kemungkinan pengajuan ganda: perihal, rekening, dan nominal sama dengan {$d['nomor']} (baris {$d['row']}).";
            }
            $ganda = array_column($plan['nomor']['duplikat'], 'nomor');
            foreach ($plan['nomor']['perihal_sama'] ?? [] as $d) {
                if (! in_array($d['nomor'], $ganda, true)) {
                    $plan['warnings'][] = "Perihal yang sama sudah tercatat di sheet: {$d['nomor']} (baris {$d['row']}). Pastikan bukan pengajuan dobel.";
                }
            }
            if ($plan['nomor']['nomor_ganda']) {
                $plan['warnings'][] = 'Ada nomor ganda di sheet: '.implode(', ', $plan['nomor']['nomor_ganda']).'.';
            }
        }

        if (! $p->isNonRka()) {
            $plan['rka'] = $this->rkaPlan($p, $plan['nomor']['nomor'] ?? $p->nomor ?? '');
            if ($plan['rka']['error'] ?? null) {
                $plan['warnings'][] = $plan['rka']['error'];
            } elseif (($plan['rka']['status'] ?? null) === 'melebihi') {
                $plan['warnings'][] = 'Nilai pengajuan melebihi sisa pagu RKA (sisa '.Rupiah::format($plan['rka']['sisa']).'). RKA tetap ditulis dan form ditandai "Melebihi RKA".';
            }
            if (! empty($plan['rka']['kolom_minimal'])) {
                $plan['warnings'][] = 'Semua slot pengajuan kode '.$p->rka_kode.' sudah terisi. Saat diproses, kolom slot '
                    .$plan['rka']['slot'].' (No / Nominal / Sisa) dibuat di kanan tab '.$plan['rka']['tab'].'.';
            }
        }

        return $plan;
    }

    private function rkaPlan(Pengajuan $p, string $nomor): array
    {
        if (! $p->rka_kode) {
            return ['ok' => false, 'error' => 'Kode RKA belum dipilih. Pilih kode atau tandai Non RKA.'];
        }
        if ($p->processed_rka_at) {
            return ['ok' => true, 'error' => null, 'pagu' => $p->rka_pagu, 'terpakai' => $p->rka_terpakai,
                'sisa' => $p->rka_sisa, 'status' => $p->rka_status, 'keterangan' => $p->rka_catatan, 'cells' => [], 'tab' => $p->rka_tab];
        }

        $found = $this->rka->findKode($p->rka_kode, $p->tanggal, $p->rka_tab);
        if (! $found) {
            return ['ok' => false, 'error' => "Kode {$p->rka_kode} tidak ditemukan di tab bulan ini maupun bulan lalu."];
        }
        $tab = $this->rka->tab($found['tab']);
        // Per kode RKA: slot kosong pertama di baris-baris kode itu (pilihan baris tidak dipakai lagi).
        $hasil = RkaCalculator::plan($tab, $p->rka_kode, null, $p->total, $nomor);

        return $hasil + ['tab' => $found['tab']];
    }

    public function process(Pengajuan $p): array
    {
        if ($p->total <= 0) {
            throw new RuntimeException('Total pengajuan masih Rp0.');
        }
        if (! $p->processed_sheet_at && (trim((string) $p->bank) === '' || trim((string) $p->rekening_nomor) === '' || trim((string) $p->rekening_nama) === '')) {
            throw new RuntimeException('Rekening tujuan belum lengkap. Klik Ubah untuk mengisinya.');
        }
        $catatan = [];

        // 1–2. Sheet Nomor Pengajuan
        if (! $p->processed_sheet_at) {
            $a = $this->nomor->analyze($p->digunakan_untuk, $p->rekening_nomor, $p->total);
            $this->nomor->write(
                $a['row'],
                TanggalIndonesia::sheet($p->tanggal),
                $a['nomor'],
                $p->digunakan_untuk,
                $p->rekeningSheet(),
                Rupiah::format($p->total),
                $p->sumber_dana,
            );
            $p->forceFill([
                'nomor' => $a['nomor'],
                'sheet_row' => $a['row'],
                'processed_sheet_at' => now(),
            ])->save();
            foreach ($a['duplikat'] as $d) {
                $catatan[] = "Kemungkinan pengajuan ganda dengan {$d['nomor']} (baris {$d['row']}).";
            }
            $cek = $this->nomor->readRow($a['row']);
            if (trim((string) ($cek[3] ?? '')) === '') {
                $catatan[] = "Kolom Pengaju (D) di baris {$a['row']} belum terisi otomatis; cek rumus di sheet.";
            }
        }

        // 3. RKA
        if ($p->isNonRka()) {
            $p->forceFill(['rka_status' => 'non_rka', 'rka_pagu' => null, 'rka_terpakai' => null, 'rka_sisa' => null])->save();
        } elseif (! $p->processed_rka_at) {
            $plan = $this->rkaPlan($p, $p->nomor);
            // Simpan angka untuk form meskipun RKA tidak bisa ditulis.
            $p->forceFill([
                'rka_pagu' => $plan['pagu'] ?? null,
                'rka_terpakai' => $plan['terpakai'] ?? null,
                'rka_sisa' => $plan['sisa'] ?? null,
                'rka_status' => $plan['status'] ?? null,
                'rka_tab' => $plan['tab'] ?? $p->rka_tab,
            ])->save();
            if (! ($plan['ok'] ?? false)) {
                $catatan[] = 'RKA belum ditulis: '.($plan['error'] ?? 'tidak diketahui');
            } else {
                $this->rka->write($plan['tab'], $plan['cells'], $plan['kolom_minimal'] ?? null);
                $p->forceFill(['processed_rka_at' => now(), 'rka_catatan' => $plan['keterangan']])->save();
                if (! empty($plan['kolom_minimal'])) {
                    $catatan[] = 'Slot RKA kode '.$p->rka_kode.' sudah penuh, jadi kolom slot '.$plan['slot'].' (No / Nominal / Sisa) dibuat di kanan tab '.$plan['tab'].'.';
                }
                if ($plan['status'] === 'melebihi') {
                    $catatan[] = 'Sisa RKA negatif ('.Rupiah::format($plan['sisa']).'): ditandai Melebihi RKA.';
                }
            }
        }

        $p->forceFill(['catatan_proses' => $catatan ? implode("\n", $catatan) : null])->save();

        return $catatan;
    }
}
