<?php

namespace App\Services\DocumentReader;

use App\Contracts\DocumentReader;

/** Tidak membaca apa pun: semua data diketik di form aplikasi. */
class ManualDocumentReader implements DocumentReader
{
    public function read(string $absolutePath, string $jenis): array
    {
        return [];
    }

    public function isAutomatic(): bool
    {
        return false;
    }
}
