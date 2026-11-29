<?php

namespace App\Services\Pengajuan;

use App\Services\Google\DriveService;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Gambar tanda tangan dari folder Drive "tanda tangan", disimpan lokal di
 * storage/app/private/ttd/<kunci>.png dengan latar putih dibuat transparan.
 */
class SignatureStore
{
    private bool $refreshed = false;

    public function __construct(private DriveService $drive)
    {
    }

    public function dir(): string
    {
        return storage_path('app/private/ttd');
    }

    /** Path PNG transparan untuk penanda tangan (bendahara, kepala_unit, direktur, kabid_sdm), atau null. */
    public function path(string $key): ?string
    {
        $file = $this->dir()."/{$key}.png";
        if (! is_file($file) && ! $this->refreshed) {
            try {
                $this->refresh();
            } catch (Throwable $e) {
                report($e);
            }
        }

        return is_file($file) ? $file : null;
    }

    /**
     * Unduh ulang semua tanda tangan dari Drive.
     *
     * @return array<string, ?string> kunci => nama file Drive yang dipakai (null = tidak ada)
     */
    public function refresh(): array
    {
        $this->refreshed = true;
        File::ensureDirectoryExists($this->dir());
        $files = $this->drive->listFolder(config('bendahara.drive.folder_tanda_tangan'), 'image/');

        $hasil = [];
        foreach (config('bendahara.penandatangan') as $key => $info) {
            $hasil[$key] = null;
            foreach ($files as $f) {
                $nama = mb_strtolower($f['name']);
                foreach ($info['kata_kunci'] as $kata) {
                    if (str_contains($nama, $kata)) {
                        $png = self::transparent($this->drive->download($f['id']));
                        if ($png !== null) {
                            file_put_contents($this->dir()."/{$key}.png", $png);
                            $hasil[$key] = $f['name'];
                        }
                        continue 3;
                    }
                }
            }
        }

        return $hasil;
    }

    /** Latar terang → transparan, lalu dipotong ke area goresan. Mengembalikan bytes PNG. */
    public static function transparent(string $bytes): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }
        imagepalettetotruecolor($src);

        // Perkecil gambar besar agar cepat diproses.
        $w = imagesx($src);
        $h = imagesy($src);
        if ($w > 900) {
            $nh = (int) round($h * 900 / $w);
            $small = imagecreatetruecolor(900, $nh);
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagecopyresampled($small, $src, 0, 0, 0, 0, 900, $nh, $w, $h);
            imagedestroy($src);
            $src = $small;
            $w = 900;
            $h = $nh;
        }

        $batas = 225; // kecerahan di atas ini dianggap latar
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;
        $alpha = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($src, $x, $y);
                $a = ($c >> 24) & 0x7F;
                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;
                $lum = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                if ($lum >= $batas || $a >= 120) {
                    continue;
                }
                $opacity = min(1.0, ($batas - $lum) / 140);
                $alpha[$y][$x] = [$r, $g, $b, max($a, 127 - (int) round($opacity * 127))];
                $minX = min($minX, $x);
                $maxX = max($maxX, $x);
                $minY = min($minY, $y);
                $maxY = max($maxY, $y);
            }
        }
        if ($maxX < 0) {
            return null;
        }

        $pad = 4;
        $minX = max(0, $minX - $pad);
        $minY = max(0, $minY - $pad);
        $maxX = min($w - 1, $maxX + $pad);
        $maxY = min($h - 1, $maxY + $pad);
        $ow = $maxX - $minX + 1;
        $oh = $maxY - $minY + 1;

        $out = imagecreatetruecolor($ow, $oh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 127));
        foreach ($alpha as $y => $cols) {
            foreach ($cols as $x => [$r, $g, $b, $a]) {
                imagesetpixel($out, $x - $minX, $y - $minY, imagecolorallocatealpha($out, $r, $g, $b, $a));
            }
        }

        ob_start();
        imagepng($out);
        $png = ob_get_clean();
        imagedestroy($src);
        imagedestroy($out);

        return $png;
    }
}
