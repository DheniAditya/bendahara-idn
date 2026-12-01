<?php

namespace App\Services\Beranda;

use App\Models\Pengajuan;
use App\Models\Surat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Posisi tiap pengajuan di alur kerja: Masuk (perlu tindakan) → Diproses (siap surat) → Diajukan (masuk surat).
 * Dipakai menu samping (angka antrean), Beranda, dan daftar Pengajuan. Hasil dihitung sekali per request.
 */
class Antrean
{
    public const STATUS = [
        'semua' => 'Semua',
        'perlu' => 'Perlu tindakan',
        'siap' => 'Siap surat',
        'surat' => 'Masuk surat',
    ];

    private ?array $terpakai = null;

    private ?array $hitung = null;

    private ?Surat $suratTerakhir = null;

    private bool $suratDimuat = false;

    /** Nilai ?status= yang sah, selain itu "semua". */
    public static function filter(mixed $nilai): string
    {
        return is_string($nilai) && array_key_exists($nilai, self::STATUS) ? $nilai : 'semua';
    }

    /** @return array<string, Surat> nomor pengajuan => surat pertama yang memuatnya */
    public function terpakai(): array
    {
        return $this->terpakai ??= Surat::nomorTerpakai();
    }

    public function query(string $status = 'semua'): Builder
    {
        $nomorSurat = array_keys($this->terpakai());

        return match ($status) {
            'perlu' => Pengajuan::query()->belumSelesai(),
            'siap' => Pengajuan::query()->selesai()
                ->whereNotIn('sumber_dana', $this->dikecualikan())
                ->where(fn ($w) => $w->whereNull('nomor')->orWhereNotIn('nomor', $nomorSurat)),
            'surat' => Pengajuan::query()->whereIn('nomor', $nomorSurat),
            default => Pengajuan::query(),
        };
    }

    /** @return array{perlu:int, siap:int, siap_total:int} */
    public function hitung(): array
    {
        if ($this->hitung === null) {
            $siap = $this->query('siap');
            $this->hitung = [
                'perlu' => $this->query('perlu')->count(),
                'siap' => (clone $siap)->count(),
                'siap_total' => (int) (clone $siap)->sum('total'),
            ];
        }

        return $this->hitung;
    }

    public function suratTerakhir(): ?Surat
    {
        if (! $this->suratDimuat) {
            $this->suratTerakhir = Surat::query()->latest('tanggal')->latest('id')->first();
            $this->suratDimuat = true;
        }

        return $this->suratTerakhir;
    }

    /** @return array{0:string, 1:string} [label, kelas badge] */
    public function status(Pengajuan $p): array
    {
        if ($p->processed_sheet_at === null) {
            return ['Draft', ''];
        }
        if (! $p->isProcessed()) {
            return ['RKA belum', 'warn'];
        }
        if ($p->nomor && isset($this->terpakai()[$p->nomor])) {
            return ['Masuk surat', 'info'];
        }
        if (in_array($p->sumber_dana, $this->dikecualikan(), true)) {
            return ['Diproses', 'ok'];
        }

        return ['Siap surat', 'ok'];
    }

    private function dikecualikan(): array
    {
        return config('bendahara.surat.sumber_dikecualikan', []);
    }
}
