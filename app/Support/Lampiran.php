<?php

namespace App\Support;

use App\Models\Pengajuan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Lampiran form pengajuan: file (PDF / JPG / PNG) yang digabung di belakang form, atau link
 * (Google Drive, dll.) yang dicantumkan di halaman "Lampiran (Link)" dan bisa diklik.
 * Disimpan di kolom lampiran_files: file = {path, name}, link = {url, name}.
 * Dipakai semua jenis pengajuan: baru, form PDF masuk, reimburse, nota tagihan, uang saku, tunjangan.
 */
class Lampiran
{
    /** Aturan validasi untuk input lampiran[] (opsional). */
    public const ATURAN = ['nullable', 'array', 'max:20'];

    public const ATURAN_FILE = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:20480'];

    public const PESAN = ['lampiran.*.mimes' => 'Lampiran harus PDF, JPG, atau PNG.'];

    /** Aturan validasi teks link lampiran (satu link per baris). */
    public const ATURAN_LINK = ['nullable', 'string', 'max:5000'];

    /**
     * Simpan lampiran baru di belakang lampiran yang sudah ada; hapus yang dicentang dulu.
     * Tidak memanggil save(); pemanggil yang menyimpan model.
     *
     * @param  UploadedFile[]|null  $baru
     * @param  int[]  $hapus  index lampiran lama yang dihapus
     * @param  string|null  $link  teks link lampiran, satu per baris ("Judul | https://..." atau link saja)
     * @param  string  $field  nama input link untuk pesan galat
     *
     * @throws ValidationException bila ada baris link yang tidak valid
     */
    public static function simpan(Pengajuan $p, ?array $baru, array $hapus = [], ?string $link = null, string $field = 'lampiran_tautan'): void
    {
        $links = self::bacaLink($link, $field);
        $files = $p->lampiran_files ?? [];
        foreach (array_map('intval', $hapus) as $idx) {
            if (isset($files[$idx])) {
                if (! empty($files[$idx]['path'])) {
                    Storage::disk('local')->delete($files[$idx]['path']);
                }
                unset($files[$idx]);
            }
        }
        $files = array_values($files);
        foreach ($baru ?? [] as $f) {
            if (! $f instanceof UploadedFile) {
                continue;
            }
            $files[] = self::taruh($p, $f);
        }
        foreach ($links as $l) {
            $files[] = $l;
        }
        $p->lampiran_files = $files;
    }

    /**
     * Baca teks link: satu per baris, boleh "Judul | https://..." atau "Judul https://..." atau link saja.
     *
     * @return array<int, array{url:string, name:string}>
     *
     * @throws ValidationException
     */
    public static function bacaLink(?string $teks, string $field = 'lampiran_tautan'): array
    {
        $hasil = [];
        $salah = [];
        foreach (preg_split('/\R/u', (string) $teks) as $baris) {
            $baris = trim($baris);
            if ($baris === '') {
                continue;
            }
            if (! preg_match('~(https?://\S+)~i', $baris, $m) || ! filter_var($m[1], FILTER_VALIDATE_URL)) {
                $salah[] = $baris;

                continue;
            }
            $url = rtrim($m[1], '.,;)');
            $judul = trim(str_replace($m[1], '', $baris), " \t|:-–—");
            $hasil[] = ['url' => $url, 'name' => $judul !== '' ? $judul : self::judulDariUrl($url)];
        }
        if ($salah) {
            throw ValidationException::withMessages([
                $field => 'Link lampiran harus diawali http:// atau https://. Baris yang salah: '.implode('; ', array_slice($salah, 0, 3)),
            ]);
        }

        return $hasil;
    }

    /** Judul bawaan dari link: "drive.google.com/…" → "Google Drive". */
    public static function judulDariUrl(string $url): string
    {
        $host = preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST));

        return match (true) {
            str_contains($host, 'drive.google.com') => 'Google Drive',
            str_contains($host, 'docs.google.com') => 'Google Dokumen',
            $host === '' => 'Link',
            default => $host,
        };
    }

    /** true bila entri lampiran berupa link. */
    public static function adalahLink(array $f): bool
    {
        return ! empty($f['url']) && empty($f['path']);
    }

    /** @return array{path:string, name:string} */
    public static function taruh(Pengajuan $p, UploadedFile $f): array
    {
        $nama = $f->getClientOriginalName();
        $aman = preg_replace('/[^A-Za-z0-9._-]+/', '_', $nama);

        return ['path' => $f->storeAs("pengajuan/{$p->id}/lampiran", uniqid().'_'.$aman, 'local'), 'name' => $nama];
    }
}
