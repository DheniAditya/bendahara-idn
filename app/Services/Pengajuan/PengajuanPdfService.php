<?php

namespace App\Services\Pengajuan;

use App\Models\Pengajuan;
use App\Services\Tunjangan\TunjanganOverlay;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Membuat / memastikan PDF form pengajuan tersedia. */
class PengajuanPdfService
{
    /**
     * Form dari pengaju diisi langsung di atas PDF aslinya; form lain dibuat dari nol.
     *
     * @return string[] catatan
     */
    public function generate(Pengajuan $p): array
    {
        $p->loadMissing('items');
        $catatan = [];
        $rel = null;
        if ($p->mode === 'tunjangan') {
            // Form tunjangan tidak dibuat ulang: hanya ditempel tanda tangan Kepala Unit.
            $overlay = app(TunjanganOverlay::class);
            $rel = $overlay->generate($p);
            $catatan = $overlay->warnings;
        } elseif ($p->mode === 'dari_pdf' && $p->sumber_pdf_path) {
            $overlay = app(FormPengajuanOverlay::class);
            try {
                $rel = $overlay->generate($p);
                $catatan = $overlay->warnings;
            } catch (Throwable $e) {
                report($e);
                $catatan[] = 'Form asli tidak bisa diisi langsung ('.$e->getMessage().'), jadi form dibuat ulang dengan layout standar.';
            }
        }
        if ($rel === null) {
            $gen = app(FormPengajuanPdf::class);
            $rel = $gen->generate($p);
            $catatan = array_merge($catatan, $gen->warnings);
        }
        if ($p->pdf_path && $p->pdf_path !== $rel) {
            Storage::disk('local')->delete($p->pdf_path);
        }
        $p->forceFill(['pdf_path' => $rel, 'pdf_generated_at' => now()])->saveQuietly();

        return $catatan;
    }

    /** PDF terbaru (dibuat ulang bila belum ada atau data berubah); mengembalikan path absolut. */
    public function ensure(Pengajuan $p): string
    {
        $stale = ! $p->pdf_path
            || ! Storage::disk('local')->exists($p->pdf_path)
            || ($p->pdf_generated_at && $p->updated_at->gt($p->pdf_generated_at->copy()->addSeconds(2)));
        if ($stale) {
            $this->generate($p);
        }

        return Storage::disk('local')->path($p->pdf_path);
    }
}
