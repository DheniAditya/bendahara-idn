<?php

namespace App\Contracts;

/**
 * Membaca data dari dokumen (form pengajuan, invoice, kuitansi).
 * Mengembalikan array parsial berisi field yang berhasil dibaca; field
 * yang tidak terbaca tidak disertakan sehingga user mengisinya manual.
 *
 * Bentuk hasil untuk jenis "form_pengajuan" / "invoice":
 * [
 *   'digunakan_untuk' => string, 'sumber_dana' => string, 'bank' => string,
 *   'rekening_nama' => string, 'rekening_nomor' => string, 'rka_kode' => string,
 *   'items' => [['jenis'=>..., 'spesifikasi'=>..., 'volume'=>..., 'satuan'=>..., 'harga'=>int], ...],
 * ]
 */
interface DocumentReader
{
    public function read(string $absolutePath, string $jenis): array;

    /** Apakah reader ini benar-benar membaca isi dokumen (false = input manual). */
    public function isAutomatic(): bool;
}
