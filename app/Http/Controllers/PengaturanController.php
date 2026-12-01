<?php

namespace App\Http\Controllers;

use App\Services\Pengajuan\SignatureStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** Pengaturan › Tanda Tangan: lihat, ganti (unggah), hapus, dan ambil ulang tanda tangan dari Drive. */
class PengaturanController extends Controller
{
    public function __construct(private SignatureStore $ttd)
    {
    }

    public function tandaTangan(): View
    {
        $daftar = [];
        foreach (config('bendahara.penandatangan') as $key => $info) {
            $file = $this->ttd->dir()."/{$key}.png";
            $ada = is_file($file);
            $daftar[$key] = $info + [
                'ada' => $ada,
                'diubah' => $ada ? filemtime($file) : null,
                'kata_kunci' => $info['kata_kunci'] ?? [],
            ];
        }

        return view('pengaturan.tanda-tangan', ['daftar' => $daftar]);
    }

    public function gambar(string $key): BinaryFileResponse
    {
        $this->cekKunci($key);
        $file = $this->ttd->dir()."/{$key}.png";
        abort_unless(is_file($file), 404);

        return response()->file($file, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store']);
    }

    public function unggah(Request $request, string $key): RedirectResponse
    {
        $this->cekKunci($key);
        $request->validate([
            'gambar' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ], [], ['gambar' => 'gambar tanda tangan']);

        $bytes = file_get_contents($request->file('gambar')->getRealPath());
        $png = $request->boolean('hapus_latar', true) ? SignatureStore::transparent($bytes) : self::kePng($bytes);
        if ($png === null) {
            return back()->with('error', 'Gambar tidak bisa dibaca atau tidak ada goresan tanda tangan yang terdeteksi.');
        }

        File::ensureDirectoryExists($this->ttd->dir());
        file_put_contents($this->ttd->dir()."/{$key}.png", $png);

        return back()->with('success', 'Tanda tangan '.config("bendahara.penandatangan.{$key}.nama").' diganti.');
    }

    public function hapus(string $key): RedirectResponse
    {
        $this->cekKunci($key);
        File::delete($this->ttd->dir()."/{$key}.png");

        return back()->with('success', 'Tanda tangan '.config("bendahara.penandatangan.{$key}.nama").' dihapus dari aplikasi.');
    }

    public function ambilUlang(): RedirectResponse
    {
        try {
            $hasil = $this->ttd->refresh();
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Gagal mengambil tanda tangan dari Drive: '.$e->getMessage());
        }
        $ada = array_filter($hasil);
        $pesan = 'Tanda tangan diperbarui dari Drive: '.($ada ? implode(', ', array_map(fn ($k, $f) => config("bendahara.penandatangan.{$k}.nama")." ({$f})", array_keys($ada), $ada)) : 'tidak ada file yang cocok').'.';

        return back()->with('success', $pesan);
    }

    private function cekKunci(string $key): void
    {
        abort_unless(array_key_exists($key, config('bendahara.penandatangan')), 404);
    }

    /** Simpan apa adanya sebagai PNG (tanpa menghapus latar). */
    private static function kePng(string $bytes): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return null;
        }
        imagesavealpha($img, true);
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return ob_get_clean();
    }
}
