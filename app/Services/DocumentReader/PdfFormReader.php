<?php

namespace App\Services\DocumentReader;

use App\Contracts\DocumentReader;
use App\Services\Pengajuan\FormPengajuanAnalyzer;
use Throwable;

/**
 * Membaca form pengajuan PDF berbasis teks (ekspor Excel/Google Sheets/Chrome)
 * tanpa AI: posisi teks + garis tabel. Dokumen jenis lain belum didukung (input manual).
 */
class PdfFormReader implements DocumentReader
{
    public function read(string $absolutePath, string $jenis): array
    {
        if ($jenis !== 'form_pengajuan') {
            return [];
        }
        try {
            $a = FormPengajuanAnalyzer::fromFile($absolutePath);
            $data = $a->data();
            $data['_warnings'] = $a->warnings;

            return $data;
        } catch (Throwable $e) {
            report($e);

            return ['_warnings' => ['Isi PDF tidak bisa dibaca ('.$e->getMessage().'). Lengkapi data secara manual.']];
        }
    }

    public function isAutomatic(): bool
    {
        return true;
    }
}
