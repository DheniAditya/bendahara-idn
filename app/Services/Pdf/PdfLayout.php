<?php

namespace App\Services\Pdf;

use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use RuntimeException;

/**
 * Tata letak satu halaman PDF dalam koordinat halaman (pt, titik asal kiri-bawah):
 * - runs:  teks per blok BT..ET (satu sel tabel biasanya satu blok), lengkap dengan posisi tiap huruf
 * - hLines / vLines: garis tabel (segmen m/l dan sisi kotak re)
 * - fills: kotak berwarna (re f) untuk mengetahui warna latar sel
 * - images: posisi gambar (Do), mis. tanda tangan yang sudah ada
 *
 * Teks didekode oleh smalot/pdfparser; matriks transformasi dihitung sendiri
 * (urutan perkalian cm di smalot keliru sehingga posisinya bergeser).
 */
class PdfLayout
{
    public float $width = 595.28;

    public float $height = 841.89;

    /** @var array<int, array{text:string, x:float, y:float, size:float, chars:array<int,array{0:float,1:string}>}> */
    public array $runs = [];

    /** @var array<int, array{0:float,1:float,2:float}> y, x1, x2 */
    public array $hLines = [];

    /** @var array<int, array{0:float,1:float,2:float}> x, y1, y2 */
    public array $vLines = [];

    /** @var array<int, array{x:float,y:float,w:float,h:float,color:array}> */
    public array $fills = [];

    /** @var array<int, array{x:float,y:float,w:float,h:float}> */
    public array $images = [];

    public static function fromFile(string $path, int $pageNo = 1): self
    {
        $doc = (new Parser())->parseFile($path);
        $pages = $doc->getPages();
        if (! isset($pages[$pageNo - 1])) {
            throw new RuntimeException('Halaman PDF tidak ditemukan.');
        }
        $page = $pages[$pageNo - 1];
        $l = new self();

        $box = $page->get('MediaBox');
        $vals = $box ? $box->getContent() : null;
        if (is_array($vals) && count($vals) === 4) {
            $n = array_map(fn ($v) => (float) (is_object($v) ? $v->getContent() : $v), $vals);
            $l->width = $n[2] - $n[0];
            $l->height = $n[3] - $n[1];
        }

        $l->readText($page);
        $l->readGraphics($page);

        return $l;
    }

    // ------------------------------------------------------------------ teks

    /**
     * Form XObject (konten yang dibungkus "q cm /X Do Q", umum pada PDF hasil cetak ulang)
     * dibaca rekursif dengan matriksnya sendiri.
     */
    private function formXObject(Page $src, string $nama): ?\Smalot\PdfParser\XObject\Form
    {
        $x = $src->getXObject(ltrim(trim($nama), '/'));

        return $x instanceof \Smalot\PdfParser\XObject\Form ? $x : null;
    }

    /** Bungkus isi Form XObject sebagai Page agar perintah & teksnya bisa didekode (font dari Resources form). */
    private static function halamanDariForm(\Smalot\PdfParser\XObject\Form $f, Page $induk): Page
    {
        $doc = $f->getDocument();
        $isi = new \Smalot\PdfParser\PDFObject($doc, new \Smalot\PdfParser\Header([], $doc), $f->getContent(), $f->getConfig());
        $res = $f->has('Resources') ? $f->get('Resources') : $induk->get('Resources');

        return new Page($doc, new \Smalot\PdfParser\Header(['Contents' => $isi, 'Resources' => $res], $doc), null, $f->getConfig());
    }

    private static function formMatrix(\Smalot\PdfParser\XObject\Form $f): array
    {
        $m = $f->get('Matrix');
        $v = $m ? $m->getContent() : null;
        if (is_array($v) && count($v) === 6) {
            return array_map(fn ($n) => (float) (is_object($n) ? $n->getContent() : $n), array_values($v));
        }

        return [1, 0, 0, 1, 0, 0];
    }

    private function readText(Page $page, array $ctm0 = [1, 0, 0, 1, 0, 0], int $depth = 0): void
    {
        $cmds = $page->getDataCommands();
        $texts = $page->getTextArray();
        $ti = 0;

        $ctm = $ctm0;
        $stack = [];
        $tm = $tlm = [1, 0, 0, 1, 0, 0];
        $tl = 0.0;
        $fontSize = 1.0;
        $run = null;

        $show = function () use (&$ti, $texts, &$tm, &$ctm, &$fontSize, &$run) {
            $txt = $texts[$ti] ?? '';
            $ti++;
            $m = self::mul($tm, $ctm);
            $size = $fontSize * sqrt(abs($m[0] * $m[3] - $m[1] * $m[2]));
            if ($run === null) {
                $run = ['text' => '', 'x' => $m[4], 'y' => $m[5], 'size' => $size, 'chars' => []];
            }
            $run['chars'][] = [$m[4], $txt];
            $run['text'] .= $txt;
        };
        $flush = function () use (&$run) {
            if ($run !== null && trim($run['text']) !== '') {
                $run['text'] = preg_replace('/\s+/u', ' ', $run['text']);
                $this->runs[] = $run;
            }
            $run = null;
        };

        foreach ($cmds as $c) {
            $o = $c['o'];
            $arg = is_string($c['c'] ?? null) ? trim($c['c']) : '';
            switch ($o) {
                case 'q':
                    $stack[] = $ctm;
                    break;
                case 'Q':
                    $ctm = array_pop($stack) ?? [1, 0, 0, 1, 0, 0];
                    break;
                case 'cm':
                    $ctm = self::mul(self::nums($arg, 6), $ctm);
                    break;
                case 'BT':
                    $flush();
                    $tm = $tlm = [1, 0, 0, 1, 0, 0];
                    break;
                case 'ET':
                    $flush();
                    break;
                case 'Tf':
                    $p = preg_split('/\s+/', $arg);
                    $fontSize = (float) end($p);
                    break;
                case 'TL':
                    $tl = (float) $arg;
                    break;
                case 'Tm':
                    $tm = $tlm = self::nums($arg, 6);
                    break;
                case 'Td':
                case 'TD':
                    [$tx, $ty] = self::nums($arg, 2);
                    if ($o === 'TD') {
                        $tl = -$ty;
                    }
                    $tlm = self::mul([1, 0, 0, 1, $tx, $ty], $tlm);
                    $tm = $tlm;
                    break;
                case 'T*':
                    $tlm = self::mul([1, 0, 0, 1, 0, -$tl], $tlm);
                    $tm = $tlm;
                    break;
                case "'":
                case '"':
                    $tlm = self::mul([1, 0, 0, 1, 0, -$tl], $tlm);
                    $tm = $tlm;
                    $show();
                    break;
                case 'Tj':
                case 'TJ':
                    $show();
                    break;
            }
        }
        $flush();

        // getDataCommands() membuang operator Do, jadi Form XObject dicari di perintah mentah.
        if ($depth >= 4 || ! $page->getXObjects()) {
            return;
        }
        $ctm = $ctm0;
        $stack = [];
        foreach ($page->extractDecodedRawData() as $c) {
            $arg = is_string($c['c'] ?? null) ? trim($c['c']) : '';
            switch ($c['o']) {
                case 'q':
                    $stack[] = $ctm;
                    break;
                case 'Q':
                    $ctm = array_pop($stack) ?? $ctm0;
                    break;
                case 'cm':
                    $ctm = self::mul(self::nums($arg, 6), $ctm);
                    break;
                case 'Do':
                    if ($form = $this->formXObject($page, $arg)) {
                        $this->readText(self::halamanDariForm($form, $page), self::mul(self::formMatrix($form), $ctm), $depth + 1);
                    }
                    break;
            }
        }
    }

    // ------------------------------------------------------------------ garis, kotak, gambar

    private function readGraphics(Page $page, array $ctm0 = [1, 0, 0, 1, 0, 0], int $depth = 0): void
    {
        if ($page instanceof \Smalot\PdfParser\XObject\Form) {
            $v = $page->getContent();
        } else {
            $content = $page->get('Contents');
            $v = $content ? $content->getContent() : '';
        }
        if (is_array($v)) {
            $s = '';
            foreach ($v as $part) {
                $s .= $part->getContent();
            }
            $v = $s;
        }
        $v = (string) $v;
        // Buang string & array teks supaya angkanya tidak terbaca sebagai operand.
        $v = preg_replace('/\((?:\\\\.|[^\\\\)])*\)|<[0-9A-Fa-f\s]*>|\[[^\]]*\]|BI.*?EI/s', ' ', $v);

        preg_match_all('/-?\d*\.\d+|-?\d+|\/[^\s\/\[\]()<>{}%]+|[A-Za-z\'"*]+\*?/', $v, $m);
        $ctm = $ctm0;
        $stack = [];
        $ops = [];
        $nama = null;
        $path = []; // segmen & kotak menunggu operator gambar
        $cur = null;
        $fill = [0, 0, 0];
        $fillStack = [];

        foreach ($m[0] as $tok) {
            if (is_numeric($tok)) {
                $ops[] = (float) $tok;
                continue;
            }
            if ($tok[0] === '/') {
                $ops = [];
                $nama = $tok;
                continue;
            }
            switch ($tok) {
                case 'q':
                    $stack[] = $ctm;
                    $fillStack[] = $fill;
                    break;
                case 'Q':
                    $ctm = array_pop($stack) ?? [1, 0, 0, 1, 0, 0];
                    $fill = array_pop($fillStack) ?? [0, 0, 0];
                    break;
                case 'cm':
                    if (count($ops) >= 6) {
                        $ctm = self::mul(array_slice($ops, -6), $ctm);
                    }
                    break;
                case 'rg':
                    if (count($ops) >= 3) {
                        $fill = array_map(fn ($n) => (int) round($n * 255), array_slice($ops, -3));
                    }
                    break;
                case 'g':
                    if ($ops) {
                        $g = (int) round(end($ops) * 255);
                        $fill = [$g, $g, $g];
                    }
                    break;
                case 'm':
                    if (count($ops) >= 2) {
                        $cur = self::pt(array_slice($ops, -2), $ctm);
                    }
                    break;
                case 'l':
                    if (count($ops) >= 2 && $cur) {
                        $to = self::pt(array_slice($ops, -2), $ctm);
                        $path[] = ['seg', $cur, $to];
                        $cur = $to;
                    }
                    break;
                case 're':
                    if (count($ops) >= 4) {
                        [$x, $y, $w, $h] = array_slice($ops, -4);
                        $a = self::pt([$x, $y], $ctm);
                        $b = self::pt([$x + $w, $y + $h], $ctm);
                        $path[] = ['rect', $a, $b];
                    }
                    break;
                case 'S': case 's':
                    foreach ($path as $p) {
                        $this->addStroke($p);
                    }
                    $path = [];
                    break;
                case 'f': case 'F': case 'f*': case 'B': case 'B*': case 'b': case 'b*':
                    foreach ($path as $p) {
                        if ($p[0] === 'rect') {
                            $this->addFill($p, $fill);
                        }
                        if (in_array($tok, ['B', 'B*', 'b', 'b*'], true)) {
                            $this->addStroke($p);
                        }
                    }
                    $path = [];
                    break;
                case 'n': case 'W': case 'W*':
                    if ($tok === 'n') {
                        $path = [];
                    }
                    break;
                case 'Do':
                    if ($nama !== null && $depth < 4 && ($form = $this->formXObject($page, $nama))) {
                        $this->readGraphics($form, self::mul(self::formMatrix($form), $ctm), $depth + 1);
                        break;
                    }
                    $a = self::pt([0, 0], $ctm);
                    $b = self::pt([1, 1], $ctm);
                    $this->images[] = ['x' => min($a[0], $b[0]), 'y' => min($a[1], $b[1]),
                        'w' => abs($b[0] - $a[0]), 'h' => abs($b[1] - $a[1])];
                    break;
            }
            $ops = [];
        }
    }

    private function addStroke(array $p): void
    {
        [$kind, $a, $b] = $p;
        if ($kind === 'rect') {
            $this->addFill($p, null);

            return;
        }
        if (abs($a[1] - $b[1]) < 0.6) {
            $this->hLines[] = [($a[1] + $b[1]) / 2, min($a[0], $b[0]), max($a[0], $b[0])];
        } elseif (abs($a[0] - $b[0]) < 0.6) {
            $this->vLines[] = [($a[0] + $b[0]) / 2, min($a[1], $b[1]), max($a[1], $b[1])];
        }
    }

    private function addFill(array $p, ?array $color): void
    {
        [, $a, $b] = $p;
        $x = min($a[0], $b[0]);
        $y = min($a[1], $b[1]);
        $w = abs($b[0] - $a[0]);
        $h = abs($b[1] - $a[1]);
        // Kotak sangat tipis dipakai sebagai garis.
        if ($w < 1.2 && $h > 2) {
            $this->vLines[] = [$x + $w / 2, $y, $y + $h];
        } elseif ($h < 1.2 && $w > 2) {
            $this->hLines[] = [$y + $h / 2, $x, $x + $w];
        } elseif ($color !== null) {
            $this->fills[] = ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'color' => $color];
        }
    }

    // ------------------------------------------------------------------ pencarian

    /** Run pertama yang memuat teks (tanpa beda huruf besar/kecil & spasi). */
    public function find(string $needle, ?callable $filter = null): ?array
    {
        foreach ($this->findAll($needle) as $r) {
            if (! $filter || $filter($r)) {
                return $r;
            }
        }

        return null;
    }

    /** @return array<int, array> run yang memuat teks, ditambah posisi awal/akhir teks yang dicari */
    public function findAll(string $needle): array
    {
        $n = self::squash($needle);
        $hasil = [];
        foreach ($this->runs as $r) {
            $hay = self::squash($r['text']);
            $pos = mb_strpos($hay, $n);
            if ($pos === false) {
                continue;
            }
            // petakan indeks teks-tanpa-spasi ke huruf asli
            $idx = 0;
            $start = $end = null;
            foreach ($r['chars'] as $k => [$cx, $ct]) {
                $len = mb_strlen(self::squash($ct));
                if ($start === null && $idx + $len > $pos) {
                    $start = $k;
                }
                if ($idx + $len >= $pos + mb_strlen($n)) {
                    $end = $k;
                    break;
                }
                $idx += $len;
            }
            $r['match_x1'] = $r['chars'][$start ?? 0][0];
            $r['match_x2'] = $this->charEnd($r, $end ?? count($r['chars']) - 1);
            $hasil[] = $r;
        }

        return $hasil;
    }

    /** Perkiraan ujung kanan huruf ke-k (pakai posisi huruf berikutnya bila ada). */
    public function charEnd(array $run, int $k): float
    {
        if (isset($run['chars'][$k + 1])) {
            return $run['chars'][$k + 1][0];
        }

        return $run['chars'][$k][0] + $run['size'] * 0.5 * max(1, mb_strlen($run['chars'][$k][1]));
    }

    public function runEnd(array $run): float
    {
        return $this->charEnd($run, count($run['chars']) - 1);
    }

    /** Run dalam kotak (y = baseline). */
    public function runsIn(float $x1, float $x2, float $yBottom, float $yTop): array
    {
        $hasil = array_values(array_filter($this->runs, fn ($r) => $r['x'] >= $x1 - 0.5 && $r['x'] < $x2
            && $r['y'] >= $yBottom && $r['y'] <= $yTop));
        usort($hasil, fn ($a, $b) => [round(-$a['y']), $a['x']] <=> [round(-$b['y']), $b['x']]);

        return $hasil;
    }

    /** Garis vertikal yang memotong ketinggian y, urut dari kiri. */
    public function vLinesAt(float $y, float $tol = 0.5): array
    {
        $xs = [];
        foreach ($this->vLines as [$x, $y1, $y2]) {
            if ($y >= $y1 - $tol && $y <= $y2 + $tol) {
                $xs[] = round($x, 1);
            }
        }
        $xs = array_values(array_unique($xs));
        sort($xs);

        return self::dedupe($xs);
    }

    /** Garis horizontal yang memotong posisi x, urut dari atas (y besar) ke bawah. */
    public function hLinesAt(float $x, float $tol = 0.5): array
    {
        $ys = [];
        foreach ($this->hLines as [$y, $x1, $x2]) {
            if ($x >= $x1 - $tol && $x <= $x2 + $tol) {
                $ys[] = round($y, 1);
            }
        }
        $ys = array_values(array_unique($ys));
        rsort($ys);

        return self::dedupe($ys);
    }

    /** Warna latar di titik (kotak berwarna terkecil yang memuatnya), default putih. */
    public function fillAt(float $x, float $y): array
    {
        $best = null;
        foreach ($this->fills as $f) {
            if ($x >= $f['x'] && $x <= $f['x'] + $f['w'] && $y >= $f['y'] && $y <= $f['y'] + $f['h']) {
                if (! $best || $f['w'] * $f['h'] < $best['w'] * $best['h']) {
                    $best = $f;
                }
            }
        }

        return $best['color'] ?? [255, 255, 255];
    }

    // ------------------------------------------------------------------ util

    public static function squash(string $s): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', $s));
    }

    private static function dedupe(array $vals, float $gap = 1.2): array
    {
        $out = [];
        foreach ($vals as $v) {
            if (! $out || abs(end($out) - $v) > $gap) {
                $out[] = $v;
            }
        }

        return $out;
    }

    private static function nums(string $s, int $n): array
    {
        $p = array_map('floatval', preg_split('/\s+/', trim($s)));

        return array_pad(array_slice($p, -$n), $n, 0.0);
    }

    /** Matriks PDF [a b c d e f]: hasil = A × B. */
    public static function mul(array $a, array $b): array
    {
        return [
            $a[0] * $b[0] + $a[1] * $b[2],
            $a[0] * $b[1] + $a[1] * $b[3],
            $a[2] * $b[0] + $a[3] * $b[2],
            $a[2] * $b[1] + $a[3] * $b[3],
            $a[4] * $b[0] + $a[5] * $b[2] + $b[4],
            $a[4] * $b[1] + $a[5] * $b[3] + $b[5],
        ];
    }

    private static function pt(array $p, array $m): array
    {
        return [$p[0] * $m[0] + $p[1] * $m[2] + $m[4], $p[0] * $m[1] + $p[1] * $m[3] + $m[5]];
    }
}
