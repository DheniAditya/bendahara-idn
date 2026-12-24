<?php

namespace App\Support;

/**
 * Membaca kolom Rekening di sheet Nomor Pengajuan (ditulis tangan dengan banyak gaya, mis.
 * "BSI a.n Nama 720…", "BCA (014) 572… A/N NAMA", "BSI a/n Nama : X No. Rekening : 720…")
 * menjadi daftar rekening unik: satu entri per nomor rekening.
 */
class RekeningSheet
{
    private const BANK = [
        'BSI' => 'BSI', 'BCA' => 'BCA', 'BRI' => 'BRI', 'BNI' => 'BNI', 'BTN' => 'BTN', 'MANDIRI' => 'Mandiri',
        'MUAMALAT' => 'Muamalat', 'CIMB NIAGA' => 'CIMB Niaga', 'CIMB' => 'CIMB Niaga', 'BPD JATENG' => 'BPD Jateng',
    ];

    /** Kata yang tetap huruf besar saat nama KAPITAL dirapikan. */
    private const SINGKATAN = ['IDN', 'PT', 'CV', 'UD', 'THR', 'PSB', 'SMK', 'SMP'];

    /** @return array{bank: string, nomor: string, nama: string}|null null bila tidak ada nomor rekening */
    public static function urai(string $teks): ?array
    {
        $t = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $teks));
        $t = preg_replace('/\(\d{3}\)/', ' ', $t); // kode bank, mis. (014)

        if (! preg_match_all('/\d(?:[ .\-]?\d){7,}/', $t, $m)) {
            return null;
        }
        usort($m[0], fn ($a, $b) => strlen($b) <=> strlen($a));
        $mentah = $m[0][0];
        $nomor = preg_replace('/\D+/', '', $mentah);
        $t = str_replace($mentah, ' ', $t);

        $bank = '';
        foreach (self::BANK as $kunci => $label) {
            $pola = '/(?<![a-z])'.str_replace(' ', '\s+', $kunci).'(?![a-z])/i';
            if (preg_match($pola, $t)) {
                $bank = $label;
                $t = preg_replace($pola, ' ', $t, 1);
                break;
            }
        }

        $t = preg_replace('/\bno\.?\s*rek(ening)?\b\.?\s*:?/i', ' ', $t);
        $t = preg_replace('/\b(bank|rek(ening)?)\b\s*:?/i', ' ', $t);
        $t = preg_replace('~(?<![a-z])(a\s*[./]\s*n\b\.?|/n\b|an\b(?=\s))~i', ' ', $t);
        $t = preg_replace('/\bnama\s*:/i', ' ', $t);
        $t = preg_replace('/\(\s*\)|\\\\/', ' ', $t);
        $nama = trim(preg_replace('/\s+/', ' ', $t), " \t/:;,-");

        return ['bank' => $bank, 'nomor' => $nomor, 'nama' => self::rapikanNama($nama)];
    }

    /**
     * @param  array<int, string>  $sel  isi kolom Rekening
     * @return array{rekening: array<int, array{bank: string, nomor: string, nama: string, jumlah: int}>, dilewati: string[]}
     */
    public static function kumpulkan(array $sel): array
    {
        $grup = [];
        $dilewati = [];
        foreach ($sel as $teks) {
            if (trim((string) $teks) === '') {
                continue;
            }
            $r = self::urai((string) $teks);
            if ($r === null) {
                $dilewati[] = trim((string) $teks).' (nomor rekening tidak terbaca)';

                continue;
            }
            $g = &$grup[$r['nomor']];
            $g ??= ['jumlah' => 0, 'bank' => [], 'nama' => []];
            $g['jumlah']++;
            if ($r['bank'] !== '') {
                $g['bank'][$r['bank']] = ($g['bank'][$r['bank']] ?? 0) + 1;
            }
            if ($r['nama'] !== '') {
                $g['nama'][$r['nama']] = ($g['nama'][$r['nama']] ?? 0) + 1;
            }
            unset($g);
        }

        $daftar = [];
        foreach ($grup as $nomor => $g) {
            $nomor = (string) $nomor;
            if (! $g['bank'] || ! $g['nama']) {
                $dilewati[] = $nomor.' '.(array_key_first($g['nama']) ?? '').' ('.($g['bank'] ? 'nama' : 'bank').' tidak tertulis)';

                continue;
            }
            $daftar[] = ['bank' => self::terbanyak($g['bank']), 'nomor' => $nomor, 'nama' => self::terbanyak($g['nama']), 'jumlah' => $g['jumlah']];
        }

        // Salah ketik satu angka (bank & nama sama): pakai nomor yang paling sering dipakai.
        usort($daftar, fn ($a, $b) => $b['jumlah'] <=> $a['jumlah']);
        $hasil = [];
        foreach ($daftar as $r) {
            foreach ($hasil as $h) {
                if ($h['bank'] === $r['bank'] && strcasecmp($h['nama'], $r['nama']) === 0 && levenshtein($h['nomor'], $r['nomor']) === 1) {
                    $dilewati[] = "{$r['bank']} {$r['nomor']} a.n {$r['nama']} (beda satu angka dari {$h['nomor']} yang lebih sering dipakai, kemungkinan salah ketik)";

                    continue 2;
                }
            }
            $hasil[] = $r;
        }
        usort($hasil, fn ($a, $b) => strcasecmp($a['nama'], $b['nama']));

        return ['rekening' => $hasil, 'dilewati' => $dilewati];
    }

    /** Nama yang seluruhnya KAPITAL dijadikan huruf besar di awal kata; selain itu dibiarkan. */
    private static function rapikanNama(string $nama): string
    {
        if ($nama === '' || $nama !== mb_strtoupper($nama)) {
            return $nama;
        }

        return implode(' ', array_map(
            fn ($k) => in_array(trim($k, '().,'), self::SINGKATAN, true) ? $k : mb_convert_case($k, MB_CASE_TITLE),
            explode(' ', $nama),
        ));
    }

    /** Kunci dengan hitungan terbesar; bila seri, yang terakhir muncul (paling baru di sheet). */
    private static function terbanyak(array $hitung): string
    {
        $maks = max($hitung);

        return (string) array_key_last(array_filter($hitung, fn ($n) => $n === $maks));
    }
}
