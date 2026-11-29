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

    public function download(string $fileId): string
    {
        $resp = $this->svc()->files->get($fileId, ['alt' => 'media', 'supportsAllDrives' => true]);

        return (string) $resp->getBody();
    }
}
