<?php

namespace App\Services\Pengajuan;

use App\Services\Google\SheetsService;
use RuntimeException;

class NomorPengajuanRepository
{
    public function __construct(private SheetsService $sheets)
    {
    }

    private function id(): string
    {
        return config('bendahara.sheets.nomor_pengajuan.id');
    }

    private function tab(): string
    {
        return SheetsService::quoteTab(config('bendahara.sheets.nomor_pengajuan.tab'));
    }

    public function values(): array
    {
        return $this->sheets->get($this->id(), $this->tab().'!A1:H5000');
    }

    /** @return string[] isi kolom E (Rekening), tanpa baris judul */
    public function kolomRekening(): array
    {
        return array_map(fn ($r) => (string) ($r[0] ?? ''), $this->sheets->get($this->id(), $this->tab().'!E2:E5000'));
    }

    public function analyze(string $perihal, string $rekeningNomor, int $nominal): array
    {
        return NomorPengajuanCalculator::analyze(
            $this->values(), $perihal, $rekeningNomor, $nominal,
            config('bendahara.sheets.nomor_pengajuan.prefix_default'),
        );
    }

    /**
     * Tulis satu baris. A:C dan E:G ditulis terpisah supaya kolom D (ARRAYFORMULA Pengaju)
     * dan H (LPJ) tidak tersentuh.
     */
    public function write(int $row, string $tanggal, string $nomor, string $perihal, string $rekening, string $nominal, string $sumber): void
    {
        $cek = $this->sheets->get($this->id(), $this->tab()."!A{$row}:G{$row}");
        $isi = array_filter($cek[0] ?? [], fn ($v, $i) => $i !== 3 && trim((string) $v) !== '', ARRAY_FILTER_USE_BOTH);
        if ($isi) {
            throw new RuntimeException("Baris {$row} di sheet Nomor Pengajuan sudah berisi data. Proses dibatalkan agar tidak menimpa.");
        }

        $this->sheets->batchWrite($this->id(), [
            $this->tab()."!A{$row}:C{$row}" => [[$tanggal, $nomor, $perihal]],
            $this->tab()."!E{$row}:G{$row}" => [[$rekening, $nominal, $sumber]],
        ]);
    }

    /** @return array<int, mixed> isi A:G baris itu (tampilan) */
    public function readRow(int $row): array
    {
        return $this->sheets->get($this->id(), $this->tab()."!A{$row}:G{$row}")[0] ?? [];
    }
}
