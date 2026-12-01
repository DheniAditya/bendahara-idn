<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Rekening tujuan tersimpan, dipilih cepat saat mengisi pengajuan. */
class Rekening extends Model
{
    protected $guarded = ['id'];

    public function label(): string
    {
        return trim($this->bank.' · '.$this->nama.($this->keterangan ? ' ('.$this->keterangan.')' : ''));
    }

    /** Angka rekening tanpa kode bank "(014)", spasi, dan tanda baca. */
    public static function digit(?string $nomor): string
    {
        return preg_replace('/\D+/', '', preg_replace('/^\s*\(\d+\)\s*/', '', (string) $nomor));
    }

    /** Apakah nomor rekening pengajuan sama dengan rekening ini. */
    public function cocok(?string $nomor): bool
    {
        $a = self::digit($this->nomor);
        $b = self::digit($nomor);

        return $a !== '' && $b !== '' && ($a === $b || str_ends_with($b, $a) || str_ends_with($a, $b));
    }

    /** Nilai untuk mengisi kolom form pengajuan. */
    public function untukForm(): array
    {
        return ['bank' => $this->bank, 'rekening_nomor' => $this->nomor, 'rekening_nama' => $this->nama];
    }
}
