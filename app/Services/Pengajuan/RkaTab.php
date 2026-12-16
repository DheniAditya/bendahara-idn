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
    ];

    /**
     * Slot pengajuan: "No Pengajuan", "Nominal Pengajuan", "Sisa" (slot I), lalu "... II", "... III", dst.
     * Nomor slot boleh angka romawi atau angka biasa.
     *
     * @var array<int, array{no?:int, nom?:int, sisa?:int}> nomor slot (1-based) => index kolom
     */
    public array $slots = [];

    /** Index kolom header terakhir yang terisi (0-based); kolom slot baru ditambahkan di kanannya. */
    public int $lastCol = -1;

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
                $tab->bacaSlot($row);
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
            ];
            $isi = [];
            foreach ($tab->slots as $n => $c) {
                $isi[$n] = [
                    'no' => isset($c['no']) ? trim((string) ($r[$c['no']] ?? '')) : '',
                    'nom' => isset($c['nom']) ? Rupiah::parse($r[$c['nom']] ?? '') : 0,
                ];
            }
            $baris = &$tab->rows[array_key_last($tab->rows)];
            $baris['slots'] = $isi;
            $baris['terpakai'] = array_sum(array_column($isi, 'nom'));
            // Kunci lama (slot I & II) tetap ada untuk tampilan yang sudah memakainya.
            $baris['no1'] = $isi[1]['no'] ?? '';
            $baris['nom1'] = $isi[1]['nom'] ?? 0;
            $baris['no2'] = $isi[2]['no'] ?? '';
            $baris['nom2'] = $isi[2]['nom'] ?? 0;
            unset($baris);
            $prevKode = $kode;
            $prevSheetRow = $sheetRow;
        }

        return $tab;
    }

    /** Kenali kolom slot dari baris header; slot yang judulnya baru sebagian dilengkapi ke kanan. */
    private function bacaSlot(array $header): void
    {
        foreach ($header as $c => $cell) {
            $norm = self::norm((string) $cell);
            if ($norm !== '') {
                $this->lastCol = max($this->lastCol, $c);
            }
            if (preg_match('/^(?:no|nomor) pengajuan(?: (\S+))?$/', $norm, $m)) {
                $jenis = 'no';
            } elseif (preg_match('/^nominal pengajuan(?: (\S+))?$/', $norm, $m)) {
                $jenis = 'nom';
            } elseif (preg_match('/^sisa(?: (\S+))?$/', $norm, $m)) {
                $jenis = 'sisa';
            } else {
                continue;
            }
            $n = isset($m[1]) ? self::angkaSlot($m[1]) : 1;
            if ($n !== null && ! isset($this->slots[$n][$jenis])) {
                $this->slots[$n][$jenis] = $c;
            }
        }
        ksort($this->slots);

        // Slot yang baru ada kolom "No Pengajuan"-nya: Nominal & Sisa diambil dari dua kolom sebelah kanannya
        // (bila kolom itu belum dipakai judul lain). Judulnya ditulis saat slot itu pertama kali diisi.
        $dipakai = array_merge(array_values($this->cols), ...array_map('array_values', $this->slots));
        foreach ($this->slots as $n => $c) {
            if (isset($c['no']) && (! isset($c['nom']) || ! isset($c['sisa']))) {
                foreach (['nom' => 1, 'sisa' => 2] as $k => $geser) {
                    $kol = $c['no'] + $geser;
                    if (! isset($c[$k]) && ! in_array($kol, $dipakai, true) && trim((string) ($header[$kol] ?? '')) === '') {
                        $this->slots[$n][$k] = $kol;
                        $this->slotTanpaJudul[$n][$k] = $kol;
                        $this->lastCol = max($this->lastCol, $kol);
                    }
                }
            }
        }

        foreach ([1, 2] as $n) {
            foreach (['no', 'nom', 'sisa'] as $k) {
                if (isset($this->slots[$n][$k])) {
                    $this->cols[$k.$n] = $this->slots[$n][$k];
                }
            }
        }
    }

    /** @var array<int, array<string,int>> kolom slot yang judul header-nya belum ada */
    public array $slotTanpaJudul = [];

    /** "ii" → 2, "iv" → 4, "3" → 3; selain itu null. */
    public static function angkaSlot(string $s): ?int
    {
        if (ctype_digit($s)) {
            return (int) $s;
        }
        $nilai = ['i' => 1, 'v' => 5, 'x' => 10, 'l' => 50, 'c' => 100];
        if (! preg_match('/^[ivxlc]+$/', $s)) {
            return null;
        }
        $total = 0;
        for ($i = 0; $i < strlen($s); $i++) {
            $v = $nilai[$s[$i]];
            $berikut = $nilai[$s[$i + 1] ?? ''] ?? 0;
            $total += $v < $berikut ? -$v : $v;
        }

        return $total;
    }

    public static function romawi(int $n): string
    {
        $peta = ['C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1];
        $s = '';
        foreach ($peta as $r => $v) {
            while ($n >= $v) {
                $s .= $r;
                $n -= $v;
            }
        }

        return $s;
    }

    /** Slot yang ketiga kolomnya (No, Nominal, Sisa) diketahui. */
    public function slotLengkap(int $n): bool
    {
        return isset($this->slots[$n]['no'], $this->slots[$n]['nom'], $this->slots[$n]['sisa']);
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
            'terpakai' => array_sum(array_column($rows, 'terpakai')),
            'rows' => array_map(fn ($r) => [
                'row' => $r['row'],
                'detail' => $r['detail'] !== '' ? $r['detail'] : $r['nama'],
                'kategori' => $r['kategori'],
                'jumlah' => $r['jumlah'],
                'no1' => $r['no1'], 'nom1' => $r['nom1'],
                'no2' => $r['no2'], 'nom2' => $r['nom2'],
                'slots' => array_values(array_filter(array_map(fn ($n, $v) => $v + ['slot' => self::romawi($n)],
                    array_keys($r['slots']), $r['slots']), fn ($v) => $v['no'] !== '' || $v['nom'] !== 0)),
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
