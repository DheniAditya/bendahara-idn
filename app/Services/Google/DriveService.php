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
