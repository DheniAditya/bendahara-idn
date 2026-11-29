<?php

namespace App\Services\Pengajuan;

use App\Models\Pengajuan;
use App\Services\Pdf\PdfAttachments;
use App\Services\Pdf\PdfFonts;
use App\Services\Pdf\PdfLayout;
use App\Support\Rupiah;
use App\Support\Terbilang;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use setasign\Fpdi\Tcpdf\Fpdi;

/**
 * Mengisi form PDF dari pengaju langsung di atas file aslinya:
 * nomor, Kesesuaian Anggaran RKA, kotak status, dan tanda tangan yang belum ada.
 * Halaman lain di file asli (mis. nota) ikut disalin.
 */
class FormPengajuanOverlay
{
    private const MERAH = [192, 0, 0];

    private Fpdi $pdf;

    private array $fonts = [];

    private float $h = 0; // tinggi halaman 1

    /** @var string[] */
    public array $warnings = [];

    /** @var string[] apa saja yang diisi (untuk ditampilkan ke user) */
    public array $diisi = [];

    public function __construct(private SignatureStore $signatures)
    {
    }

    public function generate(Pengajuan $p): string
    {
        $this->warnings = [];
        $this->diisi = [];
        $src = Storage::disk('local')->path((string) $p->sumber_pdf_path);
        if (! $p->sumber_pdf_path || ! is_file($src)) {
            throw new RuntimeException('File form asli tidak ditemukan.');
        }
        $a = new FormPengajuanAnalyzer(PdfLayout::fromFile($src));

        $this->pdf = new Fpdi('L', 'pt', 'A4', true, 'UTF-8', false);
        $pdf = $this->pdf;
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->SetTitle($p->judulPdf());
        $pdf->SetAuthor('Bendahara '.config('bendahara.unit'));
        $pdf->SetCreator(config('app.name'));
        $this->fonts = PdfFonts::register($pdf);

        PdfAttachments::importAll($pdf, $src, function (int $i, float $w, float $h) use ($a, $p) {
            if ($i === 1) {
                $this->h = $h;
                $this->isi($a, $p);
            }
        });
        array_push($this->warnings, ...PdfAttachments::append($pdf, $p));

        $rel = "pengajuan/{$p->id}/".$p->namaFile();
        Storage::disk('local')->makeDirectory("pengajuan/{$p->id}");
        $pdf->Output(Storage::disk('local')->path($rel), 'F');

        return $rel;
    }

    private function isi(FormPengajuanAnalyzer $a, Pengajuan $p): void
    {
        $this->nomor($a, $p);
        $this->terbilang($a, $p);
        $this->kesesuaian($a, $p);
        $this->status($a, $p);
        $this->tandaTangan($a, $p);
    }

    // ------------------------------------------------------------------ bagian

    private function nomor(FormPengajuanAnalyzer $a, Pengajuan $p): void
    {
        if (! $p->nomor) {
            return;
        }
        $n = $a->nomor();
        if (! $n) {
            $this->warnings[] = 'Tulisan "Nomor :" tidak ditemukan di form; nomor tidak ditulis.';

            return;
        }
        if ($n['existing'] && $n['existing'] !== $p->nomor) {
            $this->cover($n['x'] - 0.5, $n['y'] - $n['size'] * 0.3, $n['cover_x2'] + 1, $n['y'] + $n['size'] * 0.95, $a->l);
        }
        $this->tulis($n['x'], $n['y'], $p->nomor, 'R', $n['size']);
        $this->diisi[] = 'nomor';
    }

    /** Tulis ulang terbilang bila sel kosong atau berisi error rumus (#NAME?, #VALUE!, ...). */
    private function terbilang(FormPengajuanAnalyzer $a, Pengajuan $p): void
    {
        $c = $a->terbilangCell();
        if (! $c || ($c['text'] !== '' && ! str_starts_with($c['text'], '#'))) {
            return;
        }
        $this->cover($c['x1'] + 0.7, $c['y1'] + 0.7, $c['x2'] - 0.7, $c['y2'] - 0.7, $a->l);
        $this->font('BI', $c['size']);
        $this->pdf->MultiCell($c['x2'] - $c['x1'] - 2, $c['y2'] - $c['y1'], Terbilang::rupiah($p->total), 0, 'C', false, 1,
            $c['x1'] + 1, $this->h - $c['y2'], true, 0, false, true, $c['y2'] - $c['y1'], 'M', true);
        $this->diisi[] = 'terbilang';
    }

    private function kesesuaian(FormPengajuanAnalyzer $a, Pengajuan $p): void
    {
        $cells = $a->rkaCells();
        if (count($cells) < 5) {
            $this->warnings[] = 'Tabel Kesesuaian Anggaran RKA tidak terbaca lengkap; angka RKA tidak ditulis.';

            return;
        }
        $nonRka = $p->isNonRka() || $p->rka_status === 'non_rka';
        if (! $nonRka && $p->rka_pagu === null) {
            return; // belum diproses
        }
        $isi = $nonRka
            ? ['kode' => 'Non RKA', 'pagu' => '-', 'terpakai' => '-', 'nilai' => Rupiah::format($p->total), 'sisa' => '-']
            : [
                'kode' => (string) $p->rka_kode,
                'pagu' => Rupiah::format($p->rka_pagu),
                'terpakai' => Rupiah::format($p->rka_terpakai),
                'nilai' => Rupiah::format($p->total),
                'sisa' => Rupiah::format($p->rka_sisa),
            ];

        foreach ($isi as $k => $teks) {
            $c = $cells[$k];
            $this->cover($c['x1'] + 0.7, $c['y1'] + 0.7, $c['x2'] - 0.7, $c['y2'] - 0.7, $a->l);
            $size = min($c['size'] * 1.1, ($c['y2'] - $c['y1']) / 1.45);
            $this->font($k === 'sisa' ? 'B' : 'R', $size);
            $this->pdf->SetTextColor(...(($k === 'sisa' && ! $nonRka && $p->rka_sisa < 0) ? self::MERAH : [0, 0, 0]));
            $this->pdf->MultiCell($c['x2'] - $c['x1'] - 2, $c['y2'] - $c['y1'], $teks, 0, 'C', false, 1,
                $c['x1'] + 1, $this->h - $c['y2'], true, 0, false, true, $c['y2'] - $c['y1'], 'M', true);
            $this->pdf->SetTextColor(0, 0, 0);
        }
        $this->diisi[] = 'kesesuaian RKA';
    }

    private function status(FormPengajuanAnalyzer $a, Pengajuan $p): void
    {
        $status = ($p->isNonRka() || $p->rka_status === 'non_rka') ? 'non_rka' : $p->rka_status;
        if (! $status) {
            return;
        }
        $boxes = $a->statusBoxes();
        if (count($boxes) < 3) {
            $this->warnings[] = 'Kotak Status Kesesuaian tidak ditemukan lengkap; status tidak dicentang.';

            return;
        }
        $pdf = $this->pdf;
        foreach ($boxes as $k => $b) {
            $this->cover($b['x1'] + 0.7, $b['y1'] + 0.7, $b['x2'] - 0.7, $b['y2'] - 0.7, $a->l);
            $s = min(($b['y2'] - $b['y1']) * 0.62, 8);
            $cx = ($b['x1'] + $b['x2']) / 2;
            $cy = $this->h - ($b['y1'] + $b['y2']) / 2;
            $x = $cx - $s / 2;
            $y = $cy - $s / 2;
            $pdf->SetDrawColor(0, 0, 0);
            $pdf->SetLineWidth(0.6);
            $pdf->Rect($x, $y, $s, $s, 'D');
            if ($k === $status) {
                $pdf->SetLineWidth(1.0);
                $pdf->Line($x + 1.2, $y + 1.2, $x + $s - 1.2, $y + $s - 1.2);
                $pdf->Line($x + $s - 1.2, $y + 1.2, $x + 1.2, $y + $s - 1.2);
            }
        }
        $this->diisi[] = 'status kesesuaian';
    }

    private function tandaTangan(FormPengajuanAnalyzer $a, Pengajuan $p): void
    {
        $slots = $a->signatureSlots();
        $cfg = config('bendahara.penandatangan');
        foreach ($slots as $key => $s) {
            foreach ($s['placeholder'] as $ph) {
                $this->cover($ph['x1'] - 1, $ph['y'] - $ph['size'] * 0.35, $ph['x2'] + 2, $ph['y'] + $ph['size'] * 1.0, $a->l);
            }
            if ($s['signed']) {
                continue;
            }
            $img = $this->signatures->path($key);
            if (! $img) {
                if (in_array($key, ['bendahara', 'kepala_unit', 'direktur'], true)) {
                    $this->warnings[] = "Tanda tangan {$cfg[$key]['nama']} tidak ditemukan di folder Drive.";
                }

                continue;
            }
            $w = 100;
            $h = 44;
            $bawah = $s['y'] + $s['size'] * 0.6;
            $this->pdf->Image($img, $s['cx'] - $w / 2, $this->h - $bawah - $h, $w, $h,
                'PNG', '', '', false, 300, '', false, false, 0, 'CB');
            $this->diisi[] = 'tanda tangan '.$cfg[$key]['nama'];
        }

        if ($p->ttdKetigaEfektif() === 'direktur' && ! isset($slots['direktur'])) {
            $this->warnings[] = 'Nilai pengajuan di atas '.Rupiah::format(config('bendahara.batas_ttd_direktur'))
                .' tetapi form ini tidak punya kolom tanda tangan Direktur Pendidikan.';
        }
    }

    // ------------------------------------------------------------------ util

    /** Tutup area (koordinat PDF, kiri-bawah) dengan warna latar setempat. */
    private function cover(float $x1, float $y1, float $x2, float $y2, PdfLayout $l): void
    {
        if ($x2 <= $x1 || $y2 <= $y1) {
            return;
        }
        $warna = $l->fillAt(($x1 + $x2) / 2, ($y1 + $y2) / 2);
        $this->pdf->SetFillColor(...$warna);
        $this->pdf->Rect($x1, $this->h - $y2, $x2 - $x1, $y2 - $y1, 'F');
    }

    /** Tulis teks dengan baseline di y (koordinat PDF). */
    private function tulis(float $x, float $y, string $teks, string $gaya, float $size): void
    {
        $this->font($gaya, $size);
        $this->pdf->SetTextColor(0, 0, 0);
        $this->pdf->Text($x, $this->h - $y, $teks, false, false, true, 0, 0, '', false, '', 0, false, 'L', 'M');
    }

    private function font(string $gaya, float $size): void
    {
        $this->pdf->SetFont($this->fonts[$gaya], '', $size);
    }
}
