<?php

namespace App\Services\Pengajuan;

use App\Services\Google\SheetsService;
use App\Support\Rupiah;

/**
 * Isi satu tab RKA (mis. "November"). Kolom ditemukan dari judul header,
 * bukan huruf kolom, karena susunan tiap tab bisa berbeda.
 */
class RkaTab
{
    /** Kunci kolom => daftar judul header yang dikenali (sudah dinormalisasi). */
    private const HEADER = [
        'tanggal' => ['tanggal'],
        'kode' => ['kode anggaran', 'kode'],
        'nama' => ['nama kegiatan', 'nama kegiatan/program', 'nama kegiatan / program', 'kegiatan'],
        'kategori' => ['kategori'],
        'detail' => ['detail', 'detail kebutuhan'],
        'jumlah' => ['jumlah'],
        'no1' => ['no pengajuan', 'nomor pengajuan'],
        'nom1' => ['nominal pengajuan'],
        'sisa1' => ['sisa'],
        'no2' => ['no pengajuan ii', 'nomor pengajuan ii'],
        'nom2' => ['nominal pengajuan ii'],
        'sisa2' => ['sisa ii'],
    ];

    /** @var array<string,int> kunci => index kolom (0-based) */
    public array $cols = [];

    public ?int $headerRow = null; // nomor baris sheet (1-based)

    /** @var array<int, array<string,mixed>> */
    public array $rows = [];

    public function __construct(public string $title)
    {
    }

    /** @param array<int, array<int, mixed>> $values hasil get UNFORMATTED_VALUE mulai A1 */
    public static function fromValues(string $title, array $values): self
    {
        $tab = new self($title);

        // Cari baris header di 6 baris pertama.
        foreach (array_slice($values, 0, 6, true) as $i => $row) {
            $found = [];
            foreach ($row as $c => $cell) {
                $norm = self::norm((string) $cell);
                foreach (self::HEADER as $key => $labels) {
                    if (! isset($found[$key]) && in_array($norm, $labels, true)) {
                        $found[$key] = $c;
                    }
                }
            }
            if (isset($found['kode'], $found['jumlah'])) {
                $tab->cols = $found;
                $tab->headerRow = $i + 1;
                break;
            }
        }
        if ($tab->headerRow === null) {
            return $tab;
        }

        $prevKode = null;
        $prevSheetRow = null;
        for ($i = $tab->headerRow; $i < count($values); $i++) {
            $r = $values[$i] ?? [];
            $sheetRow = $i + 1;
            $get = fn (string $k) => isset($tab->cols[$k]) ? ($r[$tab->cols[$k]] ?? '') : '';

            $kode = trim((string) $get('kode'));
            $nama = trim((string) $get('nama'));
            $detail = trim((string) $get('detail'));
            $jumlahRaw = $get('jumlah');
            $inherited = false;

            if ($kode === '') {
                // Sel kode yang di-merge hanya berisi nilai di baris pertama:
                // baris rincian tepat di bawahnya ikut kode sebelumnya.
                $isTotal = stripos($nama.' '.$detail, 'total') !== false;
                if ($prevKode !== null && $prevSheetRow === $sheetRow - 1 && ! $isTotal
                    && ($detail !== '' || $jumlahRaw !== '')) {
                    $kode = $prevKode;
                    $inherited = true;
                } else {
                    $prevKode = null;
                    continue;
                }
            }

            $tab->rows[] = [
                'row' => $sheetRow,
                'kode' => $kode,
                'kode_inherited' => $inherited,
                'nama' => $nama,
                'kategori' => trim((string) $get('kategori')),
                'detail' => $detail,
                'jumlah' => Rupiah::parse($jumlahRaw),
                'no1' => trim((string) $get('no1')),
                'nom1' => Rupiah::parse($get('nom1')),
                'no2' => trim((string) $get('no2')),
                'nom2' => Rupiah::parse($get('nom2')),
            ];
            $prevKode = $kode;
            $prevSheetRow = $sheetRow;
        }

        return $tab;
    }

    public function isValid(): bool
    {
        return $this->headerRow !== null;
    }

    /** Tab bisa ditulisi bila punya kolom slot I (No/Nominal/Sisa). */
    public function isWritable(): bool
    {
        return isset($this->cols['no1'], $this->cols['nom1'], $this->cols['sisa1']);
    }

    public function hasSlot2(): bool
    {
        return isset($this->cols['no2'], $this->cols['nom2'], $this->cols['sisa2']);
    }

    public function letter(string $key): string
    {
        return SheetsService::columnLetter($this->cols[$key]);
    }

    /** @return array<int, array<string,mixed>> */
    public function rowsForKode(string $kode): array
    {
        $k = self::normKode($kode);

        return array_values(array_filter($this->rows, fn ($r) => self::normKode($r['kode']) === $k));
    }

    /**
     * Cari kode berdasarkan kata kunci (kode, nama kegiatan, kategori, detail).
     *
     * @return array<int, array<string,mixed>> ringkasan per kode, urut skor
     */
    public function search(string $query, int $limit = 15): array
    {
        $tokens = self::tokens($query);
        if (! $tokens) {
            return [];
        }
        $skor = [];
        foreach ($this->rows as $r) {
            $hay = mb_strtolower($r['kode'].' '.$r['nama'].' '.$r['kategori'].' '.$r['detail']);
            $n = 0;
            foreach ($tokens as $t) {
                if (str_contains($hay, $t)) {
                    $n++;
                }
            }
            $k = self::normKode($r['kode']);
            $skor[$k] = max($skor[$k] ?? 0, $n);
        }
        $min = max(1, (int) ceil(count($tokens) * 0.6));
        $skor = array_filter($skor, fn ($n) => $n >= $min);
        arsort($skor);

        $hasil = [];
        foreach (array_slice(array_keys($skor), 0, $limit) as $k) {
            $rows = $this->rowsForKode($k);
            $hasil[] = $this->summary($rows) + ['skor' => $skor[$k]];
        }

        return $hasil;
    }

    /** @param array<int, array<string,mixed>> $rows baris-baris satu kode */
    public function summary(array $rows): array
    {
        $first = $rows[0];

        return [
            'tab' => $this->title,
            'kode' => $first['kode'],
            'nama' => $first['nama'],
            'writable' => $this->isWritable(),
            'pagu' => array_sum(array_column($rows, 'jumlah')),
            'terpakai' => array_sum(array_column($rows, 'nom1')) + array_sum(array_column($rows, 'nom2')),
            'rows' => array_map(fn ($r) => [
                'row' => $r['row'],
                'detail' => $r['detail'] !== '' ? $r['detail'] : $r['nama'],
                'kategori' => $r['kategori'],
                'jumlah' => $r['jumlah'],
                'no1' => $r['no1'], 'nom1' => $r['nom1'],
                'no2' => $r['no2'], 'nom2' => $r['nom2'],
            ], $rows),
        ];
    }

    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = str_replace(['.', ':'], '', $s);

        return preg_replace('/\s+/', ' ', $s);
    }

    public static function normKode(string $s): string
    {
        return strtoupper(preg_replace('/\s+/', '', $s));
    }

    /** @return string[] */
    public static function tokens(string $q): array
    {
        $stop = ['pengadaan', 'bulan', 'untuk', 'dan', 'atau', 'yang', 'di', 'ke', 'dari', 'biaya', 'pembelian', 'idn', 'solo', 'rp'];
        $words = preg_split('/[^\p{L}\p{N}\/]+/u', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_filter($words, fn ($w) => mb_strlen($w) >= 2 && ! in_array($w, $stop, true));

        return array_values(array_unique($words));
    }
}
