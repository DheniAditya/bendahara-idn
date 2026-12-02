<?php

namespace App\Services\Tunjangan;

use App\Models\Pengajuan;
use App\Services\Pdf\Fpdi;
use App\Services\Pdf\PdfAttachments;
use App\Services\Pdf\PdfFonts;
use App\Services\Pengajuan\SignatureStore;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Melengkapi Form Tunjangan: hanya menempel tanda tangan Kepala Unit di kolom "Disetujui oleh"
 * dan mengganti titik-titik di bawahnya dengan nama Kepala Unit (tebal). Isian lain tidak diubah.
 */
class TunjanganOverlay
{
    /** @var string[] */
    public array $warnings = [];

    /** @var string[] */
    public array $diisi = [];

    private Fpdi $pdf;

    private float $h = 841.89;

    private array $fonts = [];

    public function __construct(private SignatureStore $signatures)
    {
    }

    public function generate(Pengajuan $p): string
    {
        $this->warnings = [];
        $this->diisi = [];
        $src = Storage::disk('local')->path((string) $p->sumber_pdf_path);
        if (! $p->sumber_pdf_path || ! is_file($src)) {
            throw new RuntimeException('File form tunjangan tidak ditemukan.');
        }
        $form = TunjanganForm::fromFile($src);

        $this->pdf = new Fpdi('P', 'pt', 'A4', true, 'UTF-8', false);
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

        PdfAttachments::importAll($pdf, $src, function (int $i, float $w, float $h) use ($form) {
            if ($i === 1) {
                $this->h = $h;
                $this->disetujui($form);
            }
        });
        array_push($this->warnings, ...PdfAttachments::append($pdf, $p));

        $rel = "pengajuan/{$p->id}/".$p->namaFile();
        Storage::disk('local')->makeDirectory("pengajuan/{$p->id}");
        $pdf->Output(Storage::disk('local')->path($rel), 'F');

        return $rel;
    }

    private function disetujui(TunjanganForm $form): void
    {
        $slot = $form->slotDisetujui();
        if (! $slot) {
            $this->warnings[] = 'Kolom "Disetujui oleh" tidak ditemukan di form; tanda tangan Kepala Unit tidak ditempel.';

            return;
        }
        $nama = (string) config('bendahara.tunjangan.nama_kepala_unit', 'Salim Hartono, S.Kom');

        // Titik-titik "(........)" diganti nama Kepala Unit, tebal.
        if ($slot['titik']) {
            $r = $slot['titik'];
            $x2 = $form->l->runEnd($r);
            $this->cover($r['x'] - 1, $r['y'] - $r['size'] * 0.35, $x2 + 1, $r['y'] + $r['size'] * 0.95, $form);
            $teks = str_starts_with(trim($r['text']), '(') ? "({$nama})" : $nama;
            $size = min(9.0, max(6.5, $r['size']));
            $this->pdf->SetFont($this->fonts['B'], '', $size);
            $lebar = $this->pdf->GetStringWidth($teks);
            $this->tulis(($r['x'] + $x2) / 2 - $lebar / 2, $r['y'], $teks, 'B', $size);
            $this->diisi[] = "nama \"{$nama}\" di bawah kolom Disetujui oleh";
        }

        if ($slot['signed']) {
            $this->warnings[] = 'Kolom "Disetujui oleh" sudah bertanda tangan, jadi tidak ditempel lagi.';

            return;
        }
        $img = $this->signatures->path('kepala_unit');
        if (! $img) {
            $this->warnings[] = 'Tanda tangan '.config('bendahara.penandatangan.kepala_unit.nama').' tidak ditemukan. Atur di Pengaturan › Tanda Tangan.';

            return;
        }
        $ruang = $slot['atas'] - $slot['bawah'];
        $h = max(26, min(45, $ruang - 4));
        $w = 95;
        // Sedikit menimpa baris jabatan di bawahnya, seperti tanda tangan yang lain.
        $bawah = $slot['bawah'] - 3;
        $this->pdf->Image($img, $slot['cx'] - $w / 2, $this->h - $bawah - $h, $w, $h,
            'PNG', '', '', false, 300, '', false, false, 0, 'CB');
        $this->diisi[] = 'tanda tangan '.config('bendahara.penandatangan.kepala_unit.nama').' di kolom Disetujui oleh';
    }

    private function cover(float $x1, float $y1, float $x2, float $y2, TunjanganForm $form): void
    {
        $warna = $form->l->fillAt(($x1 + $x2) / 2, ($y1 + $y2) / 2);
        $this->pdf->SetFillColor(...$warna);
        $this->pdf->Rect($x1, $this->h - $y2, $x2 - $x1, $y2 - $y1, 'F');
    }

    private function tulis(float $x, float $y, string $teks, string $gaya, float $size): void
    {
        $this->pdf->SetFont($this->fonts[$gaya], '', $size);
        $this->pdf->SetTextColor(0, 0, 0);
        $this->pdf->Text($x, $this->h - $y, $teks, false, false, true, 0, 0, '', false, '', 0, false, 'L', 'M');
    }
}
