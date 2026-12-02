<?php

namespace App\Models;

use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pengajuan extends Model
{
    use SoftDeletes;

    /** Tahap setelah masuk surat, berurutan. kunci => [kolom, label tombol, label status] */
    public const TAHAP = [
        'cair' => ['cair_at', 'Dana cair', 'Cair'],
        'transfer' => ['transfer_at', 'Sudah ditransfer', 'Ditransfer'],
        'lpj' => ['lpj_at', 'LPJ masuk', 'LPJ masuk'],
        'selesai' => ['selesai_at', 'Selesai', 'Selesai'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'diperlukan_tanggal' => 'date',
            'lampiran_files' => 'array',
            'meta' => 'array',
            'processed_sheet_at' => 'datetime',
            'processed_rka_at' => 'datetime',
            'pdf_generated_at' => 'datetime',
            'cair_at' => 'datetime',
            'transfer_at' => 'datetime',
            'lpj_at' => 'datetime',
            'selesai_at' => 'datetime',
            'total' => 'integer',
            'rka_pagu' => 'integer',
            'rka_terpakai' => 'integer',
            'rka_sisa' => 'integer',
            'rka_row' => 'integer',
            'sheet_row' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PengajuanItem::class)->orderBy('urutan');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Sheet & RKA sudah ditulis (padanan SQL dari isProcessed()). */
    public function scopeSelesai(Builder $q): void
    {
        $q->whereNotNull('processed_sheet_at')->where(fn ($w) => $w
            ->where('rka_mode', 'non_rka')
            ->orWhere('sumber_dana', 'Titipan')
            ->orWhereNotNull('processed_rka_at'));
    }

    public function scopeBelumSelesai(Builder $q): void
    {
        $q->where(fn ($w) => $w
            ->whereNull('processed_sheet_at')
            ->orWhere(fn ($w) => $w
                ->where('rka_mode', '!=', 'non_rka')
                ->where('sumber_dana', '!=', 'Titipan')
                ->whereNull('processed_rka_at')));
    }

    /** Tahap lanjutan terakhir yang sudah ditandai (cair|transfer|lpj|selesai) atau null. */
    public function tahapTerakhir(): ?string
    {
        $hasil = null;
        foreach (self::TAHAP as $key => [$kolom]) {
            if ($this->{$kolom} !== null) {
                $hasil = $key;
            }
        }

        return $hasil;
    }

    public function isNonRka(): bool
    {
        return $this->rka_mode === 'non_rka' || $this->sumber_dana === 'Titipan';
    }

    /** Sheet & RKA sudah ditulis seluruhnya. */
    public function isProcessed(): bool
    {
        return $this->processed_sheet_at !== null
            && ($this->isNonRka() || $this->processed_rka_at !== null);
    }

    /** Format kolom Rekening di sheet Nomor Pengajuan: `BANK a.n Nama Nomor`. */
    public function rekeningSheet(): string
    {
        $nomor = preg_replace('/^\(\d+\)\s*/', '', trim($this->rekening_nomor));

        return trim($this->bank).' a.n '.trim($this->rekening_nama).' '.$nomor;
    }

    public function namaFile(): string
    {
        // Form tunjangan disimpan dengan nama file aslinya.
        if ($this->mode === 'tunjangan' && ! empty($this->meta['nama_asli'])) {
            return preg_replace('/[\\\\\/:*?"<>|]+/', '-', $this->meta['nama_asli']);
        }
        $judul = preg_replace('/[\\\\\/:*?"<>|]+/', '-', $this->digunakan_untuk);

        return 'Form Pengajuan Solo - '.trim($judul).'.pdf';
    }

    public function judulPdf(): string
    {
        if ($this->mode === 'tunjangan' && ! empty($this->meta['nama_asli'])) {
            return preg_replace('/\.pdf$/i', '', $this->meta['nama_asli']);
        }

        return 'Form Pengajuan Solo - '.trim($this->digunakan_untuk);
    }

    /** Penanda tangan kolom ketiga: null | direktur | kabid_sdm. */
    public function ttdKetigaEfektif(): ?string
    {
        return match ($this->ttd_ketiga) {
            'direktur', 'kabid_sdm' => $this->ttd_ketiga,
            'none' => null,
            default => $this->total > (int) config('bendahara.batas_ttd_direktur') ? 'direktur' : null,
        };
    }

    public function totalRupiah(): string
    {
        return Rupiah::format($this->total);
    }

    public function recalcTotal(): void
    {
        $this->total = (int) $this->items()->sum('jumlah');
    }
}
