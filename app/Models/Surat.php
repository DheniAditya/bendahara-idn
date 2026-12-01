<?php

namespace App\Models;

use App\Support\TanggalIndonesia;
use Illuminate\Database\Eloquent\Model;

/** Surat Permohonan Pencairan Dana (KU.02). */
class Surat extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'items' => 'array',
            'total_spp' => 'integer',
            'total_daftar_ulang' => 'integer',
            'total_titipan' => 'integer',
            'total' => 'integer',
        ];
    }

    public function judul(): string
    {
        return 'Surat Permohonan Pencairan Dana - '.TanggalIndonesia::panjang($this->tanggal);
    }

    public function namaFile(): string
    {
        return $this->judul().'.pdf';
    }

    /** Nomor pengajuan yang sudah pernah masuk surat (untuk menandai di daftar). */
    public static function nomorTerpakai(): array
    {
        $hasil = [];
        foreach (self::query()->latest()->get(['id', 'tanggal', 'items']) as $s) {
            foreach ($s->items as $it) {
                $hasil[$it['nomor']] ??= $s;
            }
        }

        return $hasil;
    }
}
