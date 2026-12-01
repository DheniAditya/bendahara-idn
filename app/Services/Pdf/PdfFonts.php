<?php

namespace App\Services\Pdf;

use Illuminate\Support\Facades\File;
use RuntimeException;
use TCPDF;
use TCPDF_FONTS;

/**
 * Font untuk TCPDF:
 * - caladea: pengganti Cambria (ukuran huruf sama) untuk form pengajuan.
 * - dmsans:  pengganti Google Sans untuk surat permohonan pencairan.
 */
class PdfFonts
{
    private const KELUARGA = [
        'caladea' => ['R' => 'Caladea-Regular.ttf', 'B' => 'Caladea-Bold.ttf', 'I' => 'Caladea-Italic.ttf', 'BI' => 'Caladea-BoldItalic.ttf'],
        'dmsans' => ['R' => 'DMSans-Regular.ttf', 'B' => 'DMSans-Bold.ttf', 'I' => 'DMSans-Italic.ttf', 'BI' => 'DMSans-BoldItalic.ttf'],
    ];

    /** @return array{R:string,B:string,I:string,BI:string} nama font TCPDF per gaya */
    public static function register(TCPDF $pdf, string $keluarga = 'caladea'): array
    {
        $dir = storage_path('app/private/tcpdf-fonts/');
        File::ensureDirectoryExists($dir);
        $map = self::KELUARGA[$keluarga];
        $fonts = [];
        foreach ($map as $gaya => $ttf) {
            // Penamaan sama dengan TCPDF: "Caladea-Bold.ttf" → "caladeab".
            $nama = preg_replace('/[^a-z0-9_]/', '', strtolower(pathinfo($ttf, PATHINFO_FILENAME)));
            $nama = str_replace(['bold', 'oblique', 'italic', 'regular'], ['b', 'i', 'i', ''], $nama);
            if (! is_file($dir.$nama.'.php')) {
                $nama = TCPDF_FONTS::addTTFfont(resource_path('fonts/'.$ttf), 'TrueTypeUnicode', '', 32, $dir);
                if (! $nama) {
                    throw new RuntimeException("Gagal memasang font {$ttf} untuk TCPDF.");
                }
            }
            $pdf->AddFont($nama, '', $dir.$nama.'.php');
            $fonts[$gaya] = $nama;
        }
        // Daftarkan juga sebagai satu keluarga (gaya B/I/BI) supaya <b>/<i> di writeHTML ikut font ini.
        foreach (['B', 'I', 'BI'] as $gaya) {
            $pdf->AddFont($fonts['R'], $gaya, $dir.$fonts[$gaya].'.php');
        }

        return $fonts;
    }
}
