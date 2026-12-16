<?php

namespace App\Support;

use App\Models\Pengajuan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Lampiran yang digabung di belakang form pengajuan (PDF / JPG / PNG).
 * Dipakai semua jenis pengajuan: baru, form PDF masuk, reimburse, nota tagihan, uang saku, tunjangan.
 */
class Lampiran
{
    /** Aturan validasi untuk input lampiran[] (opsional). */
    public const ATURAN = ['nullable', 'array', 'max:20'];

    public const ATURAN_FILE = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:20480'];

    public const PESAN = ['lampiran.*.mimes' => 'Lampiran harus PDF, JPG, atau PNG.'];

    /**
     * Simpan lampiran baru di belakang lampiran yang sudah ada; hapus yang dicentang dulu.
     * Tidak memanggil save(); pemanggil yang menyimpan model.
     *
     * @param  UploadedFile[]|null  $baru
     * @param  int[]  $hapus  index lampiran lama yang dihapus
     */
    public static function simpan(Pengajuan $p, ?array $baru, array $hapus = []): void
    {
        $files = $p->lampiran_files ?? [];
        foreach (array_map('intval', $hapus) as $idx) {
            if (isset($files[$idx])) {
                Storage::disk('local')->delete($files[$idx]['path']);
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
        $p->lampiran_files = $files;
    }

    /** @return array{path:string, name:string} */
    public static function taruh(Pengajuan $p, UploadedFile $f): array
    {
        $nama = $f->getClientOriginalName();
        $aman = preg_replace('/[^A-Za-z0-9._-]+/', '_', $nama);

        return ['path' => $f->storeAs("pengajuan/{$p->id}/lampiran", uniqid().'_'.$aman, 'local'), 'name' => $nama];
    }
}
