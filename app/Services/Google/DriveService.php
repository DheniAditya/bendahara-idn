<?php

namespace App\Services\Google;

use Google\Service\Drive;
use Illuminate\Support\Facades\Auth;

class DriveService
{
    private ?Drive $service = null;

    public function __construct(private GoogleClientFactory $factory)
    {
    }

    private function svc(): Drive
    {
        return $this->service ??= new Drive($this->factory->forUser(Auth::user()));
    }

    /** @return array<int, array{id:string,name:string,mimeType:string}> */
    public function listFolder(string $folderId, ?string $mimeContains = null): array
    {
        $q = sprintf("'%s' in parents and trashed = false", addslashes($folderId));
        if ($mimeContains) {
            $q .= sprintf(" and mimeType contains '%s'", addslashes($mimeContains));
        }
        $hasil = [];
        $pageToken = null;
        do {
            $resp = $this->svc()->files->listFiles([
                'q' => $q,
                'fields' => 'nextPageToken, files(id, name, mimeType)',
                'pageSize' => 200,
                'pageToken' => $pageToken,
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
            ]);
            foreach ($resp->getFiles() as $f) {
                $hasil[] = ['id' => $f->getId(), 'name' => $f->getName(), 'mimeType' => $f->getMimeType()];
            }
            $pageToken = $resp->getNextPageToken();
        } while ($pageToken);

        return $hasil;
    }

    /** File (bukan sampah) dengan nama persis di folder, atau null. */
    public function findInFolder(string $folderId, string $name): ?array
    {
        $q = sprintf("'%s' in parents and name = '%s' and trashed = false", addslashes($folderId), str_replace(["\\", "'"], ["\\\\", "\\'"], $name));
        $resp = $this->svc()->files->listFiles([
            'q' => $q,
            'fields' => 'files(id, name)',
            'pageSize' => 5,
            'supportsAllDrives' => true,
            'includeItemsFromAllDrives' => true,
        ]);
        $f = $resp->getFiles()[0] ?? null;

        return $f ? ['id' => $f->getId(), 'name' => $f->getName()] : null;
    }

    /** Unggah file ke folder; mengembalikan id file baru. */
    public function upload(string $folderId, string $name, string $localPath, string $mime = 'application/pdf'): string
    {
        $meta = new \Google\Service\Drive\DriveFile(['name' => $name, 'parents' => [$folderId]]);
        $f = $this->svc()->files->create($meta, [
            'data' => file_get_contents($localPath),
            'mimeType' => $mime,
            'uploadType' => 'multipart',
            'fields' => 'id',
            'supportsAllDrives' => true,
        ]);

        return $f->getId();
    }

    /**
     * Pastikan file ada di folder (pakai yang sudah ada bila namanya sama).
     *
     * @return array{id:string, link:string, baru:bool}
     */
    public function ensureInFolder(string $folderId, string $name, string $localPath): array
    {
        $ada = $this->findInFolder($folderId, $name);
        $id = $ada['id'] ?? $this->upload($folderId, $name, $localPath);

        return ['id' => $id, 'link' => self::viewLink($id), 'baru' => $ada === null];
    }

    /**
     * Baca teks foto / PDF scan dengan OCR bawaan Drive: diunggah sebagai Google Dokumen sementara
     * (privat, di Drive akun ini), teksnya diambil, lalu dokumennya langsung dihapus permanen.
     */
    public function ocr(string $localPath, string $mime): string
    {
        $isi = $mime === 'application/pdf' ? file_get_contents($localPath) : self::kecilkan($localPath, $mime);
        $f = $this->svc()->files->create(new \Google\Service\Drive\DriveFile([
            'name' => 'OCR sementara Bendahara (boleh dihapus)',
            'mimeType' => 'application/vnd.google-apps.document',
        ]), [
            'data' => $isi,
            'mimeType' => $mime,
            'uploadType' => 'multipart',
            'ocrLanguage' => 'id',
            'fields' => 'id',
        ]);
        try {
            return (string) $this->svc()->files->export($f->getId(), 'text/plain', ['alt' => 'media'])->getBody();
        } finally {
            try {
                $this->svc()->files->delete($f->getId());
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /** Foto kamera besar dikecilkan (sisi terpanjang 2400 px) supaya OCR cepat; arah foto HP (EXIF) diluruskan. */
    private static function kecilkan(string $path, string $mime): string
    {
        $asli = file_get_contents($path);
        $u = @getimagesize($path);
        // Tanpa ekstensi exif arah foto tidak diketahui; kirim aslinya, Drive meluruskannya sendiri.
        if (! $u || strlen($asli) < 1_800_000 || ($mime === 'image/jpeg' && ! function_exists('exif_read_data'))) {
            return $asli;
        }
        $img = @imagecreatefromstring($asli);
        if (! $img) {
            return $asli;
        }
        $putar = $mime === 'image/jpeg' ? [3 => 180, 6 => -90, 8 => 90][@exif_read_data($path)['Orientation'] ?? 1] ?? 0 : 0;
        if ($putar) {
            $img = imagerotate($img, $putar, 0);
        }
        $skala = min(1, 2400 / max(imagesx($img), imagesy($img)));
        if ($skala < 1) {
            $img = imagescale($img, (int) round(imagesx($img) * $skala));
        }
        ob_start();
        $mime === 'image/png' ? imagepng($img) : imagejpeg($img, null, 88);

        return (string) ob_get_clean() ?: $asli;
    }

    public static function viewLink(string $id): string
    {
        return "https://drive.google.com/file/d/{$id}/view?usp=sharing";
    }

    public function download(string $fileId): string
    {
        $resp = $this->svc()->files->get($fileId, ['alt' => 'media', 'supportsAllDrives' => true]);

        return (string) $resp->getBody();
    }
}
