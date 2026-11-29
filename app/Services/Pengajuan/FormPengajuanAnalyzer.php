<?php

namespace App\Services\Pengajuan;

use App\Services\Pdf\PdfLayout;
use App\Support\Rupiah;
use App\Support\TanggalIndonesia;

/**
 * Membaca form pengajuan PDF (template Excel/Google Sheets yang biasa dipakai):
 * data pengajuan + posisi bagian yang perlu diisi (nomor, kesesuaian RKA, status, tanda tangan).
 * Posisi dicari dari teks label dan garis tabel, bukan koordinat tetap, karena
 * tiap pengaju bisa memakai variasi template yang sedikit berbeda.
 */
class FormPengajuanAnalyzer
{
    public array $warnings = [];

    public function __construct(public PdfLayout $l)
    {
    }

    public static function fromFile(string $path): self
    {
        return new self(PdfLayout::fromFile($path));
    }

    /** Data pengajuan untuk mengisi model (field yang tidak terbaca tidak disertakan). */
    public function data(): array
    {
        $d = [];
        $h = $this->headerValues();
        if ($t = TanggalIndonesia::parse($h['tanggal'] ?? '')) {
            $d['tanggal'] = $t->format('Y-m-d');
        }
        if ($t = TanggalIndonesia::parse($h['diperlukan'] ?? '')) {
            $d['diperlukan_tanggal'] = $t->format('Y-m-d');
        }
        foreach (['permintaan_dari', 'digunakan_untuk'] as $k) {
            if (! empty($h[$k])) {
                $d[$k] = $h[$k];
            }
        }

        $tabel = $this->itemTable();
        if ($tabel) {
            $d['items'] = $tabel['items'];
            if ($tabel['alasan'] !== '') {
                $d['alasan_kebutuhan'] = $tabel['alasan'];
            }
            if ($tabel['sumber'] !== null) {
                $d['sumber_dana'] = $tabel['sumber'];
            }
            $d['total_form'] = $tabel['total'];
        }

        $d += $this->rekening();

        $kode = $this->rkaCells()['kode']['text'] ?? '';
        if (preg_match('~RKA/[\w\-/]+~i', $kode, $m)) {
            $d['rka_kode'] = strtoupper($m[0]);
        }
        $nomor = $this->nomor();
        if ($nomor && $nomor['existing']) {
            $d['nomor_form'] = $nomor['existing'];
        }

        return $d;
    }

    // ------------------------------------------------------------------ bagian atas

    public function nomor(): ?array
    {
        $r = $this->l->find('Nomor :') ?? $this->l->find('Nomor:');
        if (! $r) {
            return null;
        }
        // Teks setelah "Nomor :" di run yang sama atau run di kanannya (baris yang sama).
        $x2 = $r['match_x2'];
        $existing = trim(mb_substr($r['text'], mb_strpos($r['text'], ':') + 1));
        $extraRuns = array_filter($this->l->runs, fn ($o) => abs($o['y'] - $r['y']) < 1.5 && $o['x'] > $x2 && $o['x'] < $x2 + 200
            && stripos($o['text'], 'FORM PENGAJUAN') === false);
        $xEnd = $existing !== '' ? $this->l->runEnd($r) : $x2;
        foreach ($extraRuns as $o) {
            $existing = trim($existing.' '.$o['text']);
            $xEnd = max($xEnd, $this->l->runEnd($o));
        }

        return ['x' => $x2 + $r['size'] * 0.35, 'y' => $r['y'], 'size' => $r['size'],
            'existing' => $existing !== '' ? $existing : null, 'cover_x2' => $xEnd];
    }

    /** Nilai baris di bawah header Tanggal Permintaan / Diperlukan / Permintaan dari / Digunakan Untuk. */
    public function headerValues(): array
    {
        $labels = [
            'tanggal' => 'Tanggal Permintaan',
            'diperlukan' => 'Diperlukan Tanggal',
            'permintaan_dari' => 'Permintaan dari',
            'digunakan_untuk' => 'Digunakan Untuk',
        ];
        $hasil = [];
        foreach ($labels as $key => $label) {
            $r = $this->l->find($label);
            if (! $r) {
                continue;
            }
            $cell = $this->cellBelow($r);
            if (! $cell) {
                continue;
            }
            $hasil[$key] = $this->joinRuns($this->l->runsIn($cell['x1'], $cell['x2'], $cell['y1'], $cell['y2']));
        }

        return $hasil;
    }

    // ------------------------------------------------------------------ tabel rincian

    public function itemTable(): ?array
    {
        $hJenis = $this->l->find('JENIS BARANG');
        $hTotal = $this->l->find('TOTAL', fn ($r) => $hJenis && $r['y'] < $hJenis['y'] && trim(mb_strtoupper($r['text'])) === 'TOTAL');
        if (! $hJenis || ! $hTotal) {
            $this->warnings[] = 'Tabel rincian tidak terbaca.';

            return null;
        }
        $headerRow = $this->rowAround($hJenis);
        $cols = $this->l->vLinesAt(($headerRow[0] + $headerRow[1]) / 2);
        if (count($cols) < 8) {
            $this->warnings[] = 'Garis kolom tabel rincian tidak lengkap.';

            return null;
        }

        $nama = ['no' => 'No.', 'jenis' => 'JENIS BARANG', 'spesifikasi' => 'SPESIFIKASI', 'volume' => 'VOLUME',
            'satuan' => 'SATUAN', 'harga' => 'HARGA', 'jumlah' => 'JUMLAH', 'alasan' => 'ALASAN KEBUTUHAN'];
        $kolom = [];
        foreach ($nama as $k => $label) {
            $r = $this->l->find($label, fn ($r) => abs($r['y'] - $hJenis['y']) < 6);
            if (! $r) {
                continue;
            }
            $cx = ($r['match_x1'] + $r['match_x2']) / 2;
            $kolom[$k] = $this->span($cols, $cx);
        }
        if (! isset($kolom['jenis'], $kolom['jumlah'], $kolom['no'])) {
            $this->warnings[] = 'Judul kolom tabel rincian tidak lengkap.';

            return null;
        }

        // Baris: garis horizontal pada kolom No, di antara header dan baris TOTAL.
        $noMid = ($kolom['no'][0] + $kolom['no'][1]) / 2;
        $totalRow = $this->rowAround($hTotal, ($kolom['jumlah'][0] + $kolom['jumlah'][1]) / 2);
        $ys = array_values(array_filter($this->l->hLinesAt($noMid), fn ($y) => $y <= $headerRow[1] + 0.5 && $y >= $totalRow[0] - 0.5));
        $items = [];
        for ($i = 0; $i + 1 < count($ys); $i++) {
            [$top, $bot] = [$ys[$i], $ys[$i + 1]];
            if ($top - $bot < 3) {
                continue;
            }
            $cell = fn ($k) => isset($kolom[$k]) ? $this->joinRuns($this->l->runsIn($kolom[$k][0], $kolom[$k][1], $bot, $top)) : '';
            $jenis = $cell('jenis');
            $harga = Rupiah::parse($cell('harga'));
            $jumlah = Rupiah::parse($cell('jumlah'));
            if ($jenis === '' && $harga === 0 && $jumlah === 0) {
                continue;
            }
            $volume = self::angka($cell('volume'));
            if ($harga === 0 && $jumlah > 0) {
                $harga = $volume > 0 ? (int) round($jumlah / $volume) : $jumlah;
            }
            $items[] = [
                'jenis' => $jenis !== '' ? $jenis : $cell('spesifikasi'),
                'spesifikasi' => $cell('spesifikasi'),
                'volume' => $volume > 0 ? $volume : 1,
                'satuan' => $cell('satuan'),
                'harga' => $harga,
                'jumlah_form' => $jumlah,
            ];
        }

        $alasan = isset($kolom['alasan'])
            ? $this->joinRuns($this->l->runsIn($kolom['alasan'][0], $kolom['alasan'][1], $totalRow[0] + 0.5, $headerRow[1] - 0.5))
            : '';

        $total = Rupiah::parse($this->joinRuns($this->l->runsIn($kolom['jumlah'][0], $kolom['jumlah'][1], $totalRow[1], $totalRow[0])));
        $kananX = $kolom['jumlah'][1];
        $sumberTeks = $this->joinRuns(array_filter($this->l->runs, fn ($r) => $r['x'] >= $kananX - 0.5
            && $r['y'] >= $totalRow[1] && $r['y'] <= $totalRow[0]));

        return [
            'items' => $items,
            'alasan' => $alasan,
            'total' => $total,
            'sumber' => self::sumberDana($sumberTeks),
        ];
    }

    /** Sel isi TERBILANG (di kanan label) beserta teksnya. */
    public function terbilangCell(): ?array
    {
        $r = $this->l->find('TERBILANG', fn ($r) => mb_strlen($r['text']) < 15);
        if (! $r) {
            return null;
        }
        [$atas, $bawah] = $this->rowAround($r);
        $xs = $this->l->vLinesAt(($atas + $bawah) / 2);
        $ujung = $this->l->runEnd($r);
        $kanan = array_values(array_filter($xs, fn ($x) => $x > $ujung));
        if (count($kanan) < 2) {
            return null;
        }
        $cell = ['x1' => $kanan[0], 'x2' => end($kanan), 'y1' => $bawah, 'y2' => $atas, 'size' => $r['size']];
        $cell['text'] = $this->joinRuns($this->l->runsIn($cell['x1'], $cell['x2'], $bawah, $atas));

        return $cell;
    }

    // ------------------------------------------------------------------ rekening

    public function rekening(): array
    {
        $lbl = $this->l->find('Ditransfer ke');
        if (! $lbl) {
            $this->warnings[] = 'Bagian "Ditransfer ke" tidak ditemukan.';

            return [];
        }
        $batasBawah = ($this->l->find('KESESUAIAN ANGGARAN')['y'] ?? $lbl['y'] - 40) + 2;
        $batasKanan = ($this->l->find('Bismillah')['x'] ?? $this->l->width * 0.7) - 5;
        $runs = array_values(array_filter($this->l->runs, fn ($r) => $r['x'] > $lbl['match_x2'] + 2 && $r['x'] < $batasKanan
            && $r['y'] <= $lbl['y'] + $lbl['size'] * 1.2 && $r['y'] > $batasBawah));
        usort($runs, fn ($a, $b) => [-round($a['y'], 1), $a['x']] <=> [-round($b['y'], 1), $b['x']]);

        // Gabungkan run yang sebaris.
        $baris = [];
        foreach ($runs as $r) {
            $k = count($baris) - 1;
            if ($k >= 0 && abs($baris[$k]['y'] - $r['y']) < 1.5) {
                $baris[$k]['text'] .= ' '.$r['text'];
            } else {
                $baris[] = ['y' => $r['y'], 'text' => $r['text']];
            }
        }

        $hasil = [];
        $sisa = [];
        foreach ($baris as $b) {
            $t = trim($b['text']);
            $label = '';
            if (str_contains($t, ':')) {
                [$label, $t] = array_map('trim', explode(':', $t, 2));
                $label = mb_strtolower($label);
            }
            $digit = preg_replace('/\D/', '', $t);
            if (preg_match('/^(a\s*\/\s*n|a\.n\.?|an)\s+/i', $t)) {
                $hasil['rekening_nama'] ??= trim(preg_replace('/^(a\s*\/\s*n|a\.n\.?|an)\s+/i', '', $t));
            } elseif (str_contains($label, 'nama') || str_contains($label, 'a/n')) {
                $hasil['rekening_nama'] ??= $t;
            } elseif (str_contains($label, 'bank')) {
                $hasil['bank'] ??= $t;
            } elseif (str_contains($label, 'rek') || (strlen($digit) >= 6 && strlen($digit) >= 0.6 * strlen(preg_replace('/\s/', '', $t)))) {
                $hasil['rekening_nomor'] ??= $t;
            } elseif ($t !== '') {
                $sisa[] = $t;
            }
        }
        if (! isset($hasil['bank']) && $sisa) {
            $hasil['bank'] = array_shift($sisa);
        }
        if (! isset($hasil['rekening_nama']) && $sisa) {
            $hasil['rekening_nama'] = array_shift($sisa);
        }

        return $hasil;
    }

    // ------------------------------------------------------------------ kesesuaian RKA

    /** Sel nilai Kode/Pagu/Terpakai/Nilai/Sisa (koordinat PDF) beserta teks yang sudah ada. */
    public function rkaCells(): array
    {
        $labels = ['kode' => 'Kode Anggaran', 'pagu' => 'Pagu Anggaran', 'terpakai' => 'Total Terpakai',
            'nilai' => 'Nilai Pengajuan', 'sisa' => 'Sisa Anggaran'];
        $hasil = [];
        foreach ($labels as $k => $label) {
            $r = $this->l->find($label, fn ($r) => mb_strlen($r['text']) < 40);
            if (! $r) {
                continue;
            }
            $cell = $this->cellBelow($r);
            if (! $cell) {
                continue;
            }
            $runs = $this->l->runsIn($cell['x1'], $cell['x2'], $cell['y1'], $cell['y2']);
            $hasil[$k] = $cell + ['text' => $this->joinRuns($runs), 'size' => $r['size'], 'runs' => $runs];
        }

        return $hasil;
    }

    /** Kotak status: [sesuai|melebihi|non_rka => [x1,x2,y1,y2 kotak centang, label run]]. */
    public function statusBoxes(): array
    {
        $labels = ['sesuai' => 'Sesuai RKA', 'melebihi' => 'Melebihi RKA', 'non_rka' => 'Non RKA'];
        $found = [];
        foreach ($labels as $k => $label) {
            $r = $this->l->find($label, fn ($r) => mb_strlen(trim($r['text'])) <= mb_strlen($label) + 2);
            if ($r) {
                $found[$k] = $r;
            }
        }
        if (! $found) {
            return [];
        }
        // Tinggi baris = jarak antar label; batas bawah = garis horizontal terdekat di bawah label.
        $ysLabel = array_column($found, 'y');
        $jarak = count($ysLabel) > 1 ? (max($ysLabel) - min($ysLabel)) / (count($ysLabel) - 1) : reset($found)['size'] * 1.5;

        $hasil = [];
        foreach ($found as $k => $r) {
            [, $bawah] = $this->rowAround($r);
            if ($r['y'] - $bawah > $jarak * 0.8) {
                $bawah = $r['y'] - $jarak * 0.3;
            }
            $atas = $bawah + $jarak;
            $vs = array_values(array_filter($this->l->vLinesAt(($atas + $bawah) / 2), fn ($x) => $x < $r['x'] - 0.3));
            if (count($vs) >= 2) {
                $x2 = $vs[count($vs) - 1];
                $x1 = $vs[count($vs) - 2];
            } else {
                $x2 = $r['x'] - 2;
                $x1 = $x2 - $jarak * 2.5;
            }
            $hasil[$k] = ['x1' => $x1, 'x2' => $x2, 'y1' => $bawah, 'y2' => $atas, 'size' => $r['size']];
        }

        return $hasil;
    }

    // ------------------------------------------------------------------ tanda tangan

    /** Kolom tanda tangan yang dikenali: kunci => posisi, sudah bertanda tangan atau belum, placeholder. */
    public function signatureSlots(): array
    {
        $labels = ['bendahara' => '(Bendahara)', 'kepala_unit' => '(Kepala Unit)', 'direktur' => '(Direktur Pendidikan)',
            'kabid_sdm' => '(Kepala Bidang SDM)'];
        $hasil = [];
        foreach ($labels as $k => $label) {
            $r = $this->l->find($label);
            if (! $r) {
                continue;
            }
            $cx = ($r['match_x1'] + $r['match_x2']) / 2;
            $zona = ['x1' => $cx - 60, 'x2' => $cx + 60, 'y1' => $r['y'] - 2, 'y2' => $r['y'] + 60];
            $signed = false;
            foreach ($this->l->images as $img) {
                $ix = $img['x'] + $img['w'] / 2;
                $iy = $img['y'] + $img['h'] / 2;
                if ($ix > $zona['x1'] && $ix < $zona['x2'] && $iy > $zona['y1'] && $iy < $zona['y2'] + 20) {
                    $signed = true;
                }
            }
            $placeholder = array_values(array_filter($this->l->runs, fn ($o) => stripos(str_replace(' ', '', $o['text']), 'tandatangan') !== false
                && $o['x'] > $zona['x1'] - 30 && $o['x'] < $zona['x2'] && $o['y'] > $r['y'] && $o['y'] < $zona['y2']));
            $hasil[$k] = ['cx' => $cx, 'y' => $r['y'], 'size' => $r['size'], 'signed' => $signed,
                'placeholder' => array_map(fn ($o) => ['x1' => $o['x'], 'x2' => $this->l->runEnd($o), 'y' => $o['y'], 'size' => $o['size']], $placeholder)];
        }

        return $hasil;
    }

    // ------------------------------------------------------------------ geometri

    /** Batas atas & bawah baris tabel yang memuat run (garis horizontal di posisi x). */
    public function rowAround(array $run, ?float $x = null): array
    {
        $x ??= $run['x'] + 1;
        $ys = $this->l->hLinesAt($x);
        $atas = null;
        $bawah = null;
        foreach ($ys as $y) {
            if ($y > $run['y'] + $run['size'] * 0.3) {
                $atas = $y;
            } elseif ($bawah === null && $y < $run['y'] + $run['size'] * 0.3) {
                $bawah = $y;
            }
        }
        $atas ??= $run['y'] + $run['size'] * 1.1;
        $bawah ??= $run['y'] - $run['size'] * 0.5;

        return [$atas, $bawah];
    }

    /** Sel tepat di bawah sel yang memuat run label (header tabel). */
    public function cellBelow(array $label): ?array
    {
        $cx = ($label['match_x1'] + $label['match_x2']) / 2;
        $ys = $this->l->hLinesAt($cx);
        $headerBottom = null;
        $rowBottom = null;
        foreach ($ys as $y) {
            if ($y < $label['y'] + $label['size'] * 0.3) {
                if ($headerBottom === null) {
                    $headerBottom = $y;
                } elseif ($headerBottom - $y > 3) {
                    $rowBottom = $y;
                    break;
                }
            }
        }
        if ($headerBottom === null) {
            return null;
        }
        $rowBottom ??= $headerBottom - $label['size'] * 1.6;
        $mid = ($headerBottom + $rowBottom) / 2;
        $span = $this->span($this->l->vLinesAt($mid), $cx);

        return ['x1' => $span[0], 'x2' => $span[1], 'y1' => $rowBottom, 'y2' => $headerBottom];
    }

    /** Rentang kolom [x1,x2] di antara garis vertikal yang mengapit x. */
    private function span(array $xs, float $x): array
    {
        $kiri = null;
        $kanan = null;
        foreach ($xs as $v) {
            if ($v <= $x) {
                $kiri = $v;
            } elseif ($kanan === null) {
                $kanan = $v;
            }
        }

        return [$kiri ?? $x - 40, $kanan ?? $x + 40];
    }

    private function joinRuns(array $runs): string
    {
        return trim(preg_replace('/\s+/u', ' ', implode(' ', array_map(fn ($r) => trim($r['text']), $runs))));
    }

    public static function angka(string $s): float
    {
        $s = trim($s);
        if (preg_match('/^\d+,\d{1,2}$/', $s)) {
            return (float) str_replace(',', '.', $s);
        }
        if (preg_match('/^\d+\.\d{1,2}$/', $s)) {
            return (float) $s;
        }
        $d = preg_replace('/[^\d]/', '', $s);

        return $d === '' ? 0.0 : (float) $d;
    }

    public static function sumberDana(string $teks): ?string
    {
        $t = mb_strtolower(trim(preg_replace('/sumber\s*dana\s*:?/i', '', $teks)));
        if ($t === '') {
            return null;
        }
        if (str_contains($t, 'titip')) {
            return 'Titipan';
        }
        if (str_contains($t, 'daftar ulang') || preg_match('/\bdu\b/', $t)) {
            return 'Daftar Ulang';
        }
        if (str_contains($t, 'pangkal')) {
            return 'Uang Pangkal';
        }
        if (str_contains($t, 'spp')) {
            return 'SPP';
        }

        return null;
    }
}
