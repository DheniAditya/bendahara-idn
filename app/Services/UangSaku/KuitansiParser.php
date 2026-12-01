<?php

namespace App\Services\UangSaku;

use App\Support\Rupiah;
use Smalot\PdfParser\Parser;

/**
 * Membaca kuitansi simpanan siswa (PDF TCPDF "Yayasan IDN"). Satu halaman = satu kuitansi;
 * file gabungan berisi beberapa halaman juga didukung.
 */
class KuitansiParser
{
    /** @return array<int, array> kuitansi per halaman (halaman tanpa kuitansi dilewati) */
    public function parseFile(string $path): array
    {
        $hasil = [];
        foreach ((new Parser())->parseFile($path)->getPages() as $i => $page) {
            $k = self::parseText($page->getText());
            if ($k) {
                $hasil[] = $k + ['halaman' => $i + 1];
            }
        }

        return $hasil;
    }

    /**
     * @return array{nomor:string, tanggal:?string, nama:string, jumlah:int, kode_produk:string,
     *               keterangan:string, no_rekening:string, jenis:string}|null
     */
    public static function parseText(string $t): ?array
    {
        if (! preg_match('/Kuitansi\s*:\s*([\w\-\/]+)/i', $t, $m)) {
            return null;
        }
        $ambil = function (string $label) use ($t): string {
            return preg_match('/^\s*'.$label.'\s*:\s*(.*)$/mi', $t, $mm) ? trim($mm[1]) : '';
        };
        $tanggal = preg_match('/Tgl\s*:\s*(\d{4}-\d{2}-\d{2})/i', $t, $mt) ? $mt[1] : null;
        $keterangan = $ambil('Keterangan');
        $jenis = match (true) {
            stripos($keterangan, 'pengambilan') !== false || stripos($keterangan, 'penarikan') !== false => 'pengambilan',
            stripos($keterangan, 'setoran') !== false => 'setoran',
            default => 'lain',
        };

        return [
            'nomor' => $m[1],
            'tanggal' => $tanggal,
            'nama' => preg_replace('/\s+/', ' ', $ambil('Nama')),
            'jumlah' => Rupiah::parse($ambil('Jumlah')),
            'kode_produk' => strtoupper($ambil('Kode Produk')),
            'keterangan' => $keterangan,
            'no_rekening' => $ambil('No Rekening'),
            'jenis' => $jenis,
        ];
    }

    /**
     * Nama pendek untuk form: dua kata pertama; bila diawali Muhammad (dan ejaan lain),
     * ambil kata ke-2 dan ke-3. Title Case.
     */
    public static function namaPendek(string $nama): string
    {
        $kata = preg_split('/\s+/', trim($nama), -1, PREG_SPLIT_NO_EMPTY);
        if (! $kata) {
            return '';
        }
        if (self::awalanMuhammad($kata[0]) && count($kata) > 1) {
            array_shift($kata);
        }
        $pakai = array_slice($kata, 0, 2);

        return implode(' ', array_map(fn ($k) => mb_convert_case(mb_strtolower($k), MB_CASE_TITLE), $pakai));
    }

    public static function awalanMuhammad(string $kata): bool
    {
        return (bool) preg_match('/^(muhammad|muhamad|muhammmad|mohammad|mohamad|mochammad|mochamad|moch\.?|moh\.?|muh\.?|m\.?)$/i', $kata);
    }
}
