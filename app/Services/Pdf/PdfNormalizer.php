<?php

namespace App\Services\Pdf;

use RuntimeException;

/**
 * Menulis ulang PDF yang memakai xref stream / object stream (PDF 1.5+) menjadi PDF
 * dengan tabel xref klasik, supaya bisa diimpor oleh parser gratis FPDI.
 * Pengganti `qpdf --object-streams=disable` tanpa program tambahan.
 *
 * Isi objek disalin apa adanya (stream tidak didekompresi ulang), hanya objek di dalam
 * object stream yang dikeluarkan menjadi objek biasa.
 */
class PdfNormalizer
{
    private string $d;

    /** @var array<int, array{0:int,1:int,2:int}> nomor => [tipe, a, b] (1: offset,gen; 2: objstm,index) */
    private array $xref = [];

    private array $trailer = [];

    /** @var array<int, array<int,string>> objstm => [nomor => isi] */
    private array $objStmCache = [];

    /** Perlu dinormalkan? (ada xref stream) */
    public static function perlu(string $path): bool
    {
        $d = @file_get_contents($path, false, null, max(0, filesize($path) - 2048));

        return $d !== false && preg_match('/startxref\s+(\d+)/', $d, $m)
            && ! str_starts_with(ltrim((string) @file_get_contents($path, false, null, (int) $m[1], 10)), 'xref');
    }

    /** Tulis versi xref klasik dari $src ke $dest. */
    public static function normalkan(string $src, string $dest): void
    {
        $n = new self();
        $n->d = (string) file_get_contents($src);
        file_put_contents($dest, $n->tulisUlang());
    }

    private function tulisUlang(): string
    {
        if (! preg_match_all('/startxref\s+(\d+)/', $this->d, $m)) {
            throw new RuntimeException('PDF tidak punya startxref.');
        }
        $this->bacaXref((int) end($m[1]), 0);
        if (isset($this->trailer['Encrypt'])) {
            throw new RuntimeException('PDF terenkripsi tidak bisa dinormalkan.');
        }
        if (! isset($this->trailer['Root'])) {
            throw new RuntimeException('Trailer PDF tidak lengkap.');
        }

        ksort($this->xref);
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($this->xref as $num => [$tipe]) {
            if ($num === 0 || $tipe === 0) {
                continue;
            }
            $isi = $this->isiObjek($num);
            if ($isi === null || preg_match('#/Type\s*/(XRef|ObjStm)\b#', substr($isi, 0, 400))) {
                continue;
            }
            $gen = $tipe === 1 ? $this->xref[$num][2] : 0;
            $offsets[$num] = [strlen($out), $gen];
            $out .= "{$num} {$gen} obj\n".$isi."\nendobj\n";
        }

        $size = max(array_keys($offsets) ?: [0]) + 1;
        $xrefPos = strlen($out);
        $out .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($i = 1; $i < $size; $i++) {
            $out .= isset($offsets[$i])
                ? sprintf("%010d %05d n \n", $offsets[$i][0], $offsets[$i][1])
                : "0000000000 00000 f \n";
        }
        $trailer = "/Size {$size} /Root {$this->trailer['Root']}";
        foreach (['Info', 'ID'] as $k) {
            if (isset($this->trailer[$k])) {
                $trailer .= " /{$k} {$this->trailer[$k]}";
            }
        }
        $out .= "trailer\n<< {$trailer} >>\nstartxref\n{$xrefPos}\n%%EOF\n";

        return $out;
    }

    // ------------------------------------------------------------------ xref

    private function bacaXref(int $pos, int $kedalaman): void
    {
        if ($kedalaman > 50) {
            return;
        }
        $awal = ltrim(substr($this->d, $pos, 20));
        if (str_starts_with($awal, 'xref')) {
            $this->bacaXrefKlasik($pos, $kedalaman);

            return;
        }

        // xref stream: "n g obj << ... >> stream"
        if (! preg_match('/\G\s*\d+\s+\d+\s+obj\s*/', $this->d, $m, 0, $pos)) {
            throw new RuntimeException('Posisi xref tidak valid.');
        }
        [$dict, $data] = $this->streamMentah($pos + strlen($m[0]));
        $this->ambilTrailer($dict);
        $raw = $this->dekode($dict, $data);

        preg_match('#/W\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s*\]#', $dict, $w);
        $w = [(int) $w[1], (int) $w[2], (int) $w[3]];
        $lebar = array_sum($w);
        $size = preg_match('#/Size\s+(\d+)#', $dict, $s) ? (int) $s[1] : 0;
        $index = preg_match('#/Index\s*\[([^\]]*)\]#', $dict, $ix)
            ? array_map('intval', preg_split('/\s+/', trim($ix[1]))) : [0, $size];

        $p = 0;
        for ($k = 0; $k + 1 < count($index); $k += 2) {
            for ($i = 0; $i < $index[$k + 1]; $i++) {
                $num = $index[$k] + $i;
                $f = [];
                $q = $p;
                foreach ($w as $n) {
                    $v = 0;
                    for ($b = 0; $b < $n; $b++) {
                        $v = ($v << 8) | ord($raw[$q++] ?? "\0");
                    }
                    $f[] = $v;
                }
                $p += $lebar;
                $tipe = $w[0] === 0 ? 1 : $f[0];
                if (! isset($this->xref[$num])) {
                    $this->xref[$num] = [$tipe, $f[1], $f[2]];
                }
            }
        }

        if (preg_match('#/Prev\s+(\d+)#', $dict, $pv)) {
            $this->bacaXref((int) $pv[1], $kedalaman + 1);
        }
    }

    private function bacaXrefKlasik(int $pos, int $kedalaman): void
    {
        $i = strpos($this->d, 'xref', $pos) + 4;
        $t = strpos($this->d, 'trailer', $i);
        $tabel = substr($this->d, $i, $t - $i);
        $baris = preg_split('/\r\n|\r|\n/', trim($tabel));
        $num = 0;
        foreach ($baris as $b) {
            $b = trim($b);
            if (preg_match('/^(\d+)\s+(\d+)$/', $b, $m)) {
                $num = (int) $m[1];
            } elseif (preg_match('/^(\d{10})\s+(\d{5})\s+([nf])/', $b, $m)) {
                if (! isset($this->xref[$num])) {
                    $this->xref[$num] = [$m[3] === 'n' ? 1 : 0, (int) $m[1], (int) $m[2]];
                }
                $num++;
            }
        }
        $dict = $this->dictDi($t + 7);
        $this->ambilTrailer($dict);
        if (preg_match('#/XRefStm\s+(\d+)#', $dict, $xs)) {
            $this->bacaXref((int) $xs[1], $kedalaman + 1);
        }
        if (preg_match('#/Prev\s+(\d+)#', $dict, $pv)) {
            $this->bacaXref((int) $pv[1], $kedalaman + 1);
        }
    }

    private function ambilTrailer(string $dict): void
    {
        foreach (['Root', 'Info', 'Encrypt'] as $k) {
            if (! isset($this->trailer[$k]) && preg_match('#/'.$k.'\s+(\d+\s+\d+\s+R)#', $dict, $m)) {
                $this->trailer[$k] = $m[1];
            }
        }
        if (! isset($this->trailer['ID']) && preg_match('#/ID\s*(\[[^\]]*\])#', $dict, $m)) {
            $this->trailer['ID'] = $m[1];
        }
    }

    // ------------------------------------------------------------------ objek

    private function isiObjek(int $num): ?string
    {
        $e = $this->xref[$num] ?? null;
        if ($e === null || $e[0] === 0) {
            return null;
        }
        if ($e[0] === 2) {
            return $this->dariObjStm($e[1])[$num] ?? null;
        }

        $pos = $e[1];
        if (! preg_match('/\G\s*(\d+)\s+(\d+)\s+obj/', $this->d, $m, 0, $pos)) {
            return null;
        }
        $mulai = $pos + strlen($m[0]);
        $akhir = strpos($this->d, 'endobj', $mulai);
        $st = $this->posStream($mulai, $akhir === false ? strlen($this->d) : $akhir);
        if ($st === null) {
            return trim(substr($this->d, $mulai, ($akhir === false ? strlen($this->d) : $akhir) - $mulai));
        }
        [$dict, $data] = $this->streamMentah($mulai);

        return trim($dict)."\nstream\n".$data."\nendstream";
    }

    /** Posisi kata "stream" (setelah kamus) sebelum $batas, atau null. */
    private function posStream(int $mulai, int $batas): ?int
    {
        if (! preg_match('/>>\s*stream\r?\n/', $this->d, $m, PREG_OFFSET_CAPTURE, $mulai)) {
            return null;
        }

        return $m[0][1] < $batas ? $m[0][1] : null;
    }

    /** @return array{0:string,1:string} kamus dan data stream mentah (belum didekode) */
    private function streamMentah(int $mulai): array
    {
        preg_match('/>>\s*stream\r?\n/', $this->d, $m, PREG_OFFSET_CAPTURE, $mulai);
        $dict = substr($this->d, $mulai, $m[0][1] + 2 - $mulai);
        $dataMulai = $m[0][1] + strlen($m[0][0]);

        $panjang = null;
        if (preg_match('#/Length(?![0-9A-Za-z])\s+(\d+)(\s+(\d+)\s+R)?#', $dict, $l)) {
            $panjang = isset($l[2]) && $l[2] !== '' ? $this->angkaObjek((int) $l[1]) : (int) $l[1];
        }
        if ($panjang !== null && preg_match('/\G\s*endstream/', $this->d, $x, 0, $dataMulai + $panjang)) {
            return [$dict, substr($this->d, $dataMulai, $panjang)];
        }
        $akhir = strpos($this->d, 'endstream', $dataMulai);
        $data = substr($this->d, $dataMulai, $akhir - $dataMulai);

        return [$dict, preg_replace('/\r?\n$/', '', $data)];
    }

    private function angkaObjek(int $num): ?int
    {
        $isi = $this->isiObjek($num);

        return $isi !== null && is_numeric(trim($isi)) ? (int) trim($isi) : null;
    }

    /** @return array<int,string> */
    private function dariObjStm(int $stm): array
    {
        if (isset($this->objStmCache[$stm])) {
            return $this->objStmCache[$stm];
        }
        $e = $this->xref[$stm] ?? null;
        if (! $e || $e[0] !== 1 || ! preg_match('/\G\s*\d+\s+\d+\s+obj\s*/', $this->d, $m, 0, $e[1])) {
            return $this->objStmCache[$stm] = [];
        }
        [$dict, $data] = $this->streamMentah($e[1] + strlen($m[0]));
        $raw = $this->dekode($dict, $data);
        $n = preg_match('#/N\s+(\d+)#', $dict, $nn) ? (int) $nn[1] : 0;
        $first = preg_match('#/First\s+(\d+)#', $dict, $ff) ? (int) $ff[1] : 0;
        $angka = preg_split('/\s+/', trim(substr($raw, 0, $first)));
        $hasil = [];
        for ($i = 0; $i < $n; $i++) {
            $num = (int) ($angka[2 * $i] ?? 0);
            $off = (int) ($angka[2 * $i + 1] ?? 0);
            $next = isset($angka[2 * $i + 3]) ? (int) $angka[2 * $i + 3] : strlen($raw) - $first;
            $hasil[$num] = trim(substr($raw, $first + $off, $next - $off));
        }

        return $this->objStmCache[$stm] = $hasil;
    }

    private function dictDi(int $pos): string
    {
        $mulai = strpos($this->d, '<<', $pos);
        $tingkat = 0;
        $len = strlen($this->d);
        for ($i = $mulai; $i < $len - 1; $i++) {
            $dua = $this->d[$i].$this->d[$i + 1];
            if ($dua === '<<') {
                $tingkat++;
                $i++;
            } elseif ($dua === '>>') {
                $tingkat--;
                $i++;
                if ($tingkat === 0) {
                    return substr($this->d, $mulai, $i + 1 - $mulai);
                }
            }
        }

        return substr($this->d, $mulai);
    }

    /** FlateDecode (+ prediktor PNG) untuk xref stream & object stream. */
    private function dekode(string $dict, string $data): string
    {
        if (preg_match('#/Filter\s*\[?\s*/(\w+)#', $dict, $f)) {
            if ($f[1] !== 'FlateDecode') {
                throw new RuntimeException("Filter /{$f[1]} belum didukung.");
            }
            $out = @gzuncompress($data);
            if ($out === false) {
                $out = @gzinflate(substr($data, 2));
            }
            if ($out === false) {
                throw new RuntimeException('Stream xref tidak bisa didekompresi.');
            }
            $data = $out;
        }
        if (preg_match('#/Predictor\s+(\d+)#', $dict, $p) && (int) $p[1] >= 10) {
            $kolom = preg_match('#/Columns\s+(\d+)#', $dict, $c) ? (int) $c[1] : 1;
            $data = self::png($data, $kolom);
        }

        return $data;
    }

    private static function png(string $data, int $kolom): string
    {
        $out = '';
        $prev = array_fill(0, $kolom, 0);
        $baris = $kolom + 1;
        for ($i = 0; $i + $baris <= strlen($data); $i += $baris) {
            $tipe = ord($data[$i]);
            $cur = [];
            for ($j = 0; $j < $kolom; $j++) {
                $x = ord($data[$i + 1 + $j]);
                $a = $j > 0 ? $cur[$j - 1] : 0;
                $b = $prev[$j];
                $c = $j > 0 ? $prev[$j - 1] : 0;
                $v = match ($tipe) {
                    1 => $x + $a,
                    2 => $x + $b,
                    3 => $x + intdiv($a + $b, 2),
                    4 => $x + self::paeth($a, $b, $c),
                    default => $x,
                };
                $cur[$j] = $v & 0xFF;
            }
            $out .= implode('', array_map('chr', $cur));
            $prev = $cur;
        }

        return $out;
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);

        return $pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c);
    }
}
