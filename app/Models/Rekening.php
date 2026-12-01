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

    /** Nilai untuk mengisi kolom form pengajuan. */
    public function untukForm(): array
    {
        return ['bank' => $this->bank, 'rekening_nomor' => $this->nomor, 'rekening_nama' => $this->nama];
    }
}
