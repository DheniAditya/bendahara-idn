<?php

namespace App\Services\Pengajuan;

use App\Services\Google\SheetsService;
use App\Support\TanggalIndonesia;
use DateTimeInterface;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Support\Carbon;

class RkaRepository
{
    /** @var array<string, ?RkaTab> */
    private array $cache = [];

    private ?array $titles = null;

    public function __construct(private SheetsService $sheets)
    {
    }

    private function id(): string
    {
        return config('bendahara.sheets.rka.id');
    }

    /** Tab bulan tanggal pengajuan, lalu bulan sebelumnya (yang ada di spreadsheet). */
    public function candidateTabs(DateTimeInterface $tanggal): array
    {
        $t = Carbon::instance($tanggal);
        $nama = [
            TanggalIndonesia::bulan($t->month),
            TanggalIndonesia::bulan($t->copy()->startOfMonth()->subMonth()->month),
        ];
        $this->titles ??= $this->sheets->tabTitles($this->id());
        $lower = array_map('mb_strtolower', $this->titles);

        $hasil = [];
        foreach ($nama as $n) {
            $i = array_search(mb_strtolower($n), $lower, true);
            if ($i !== false) {
                $hasil[] = $this->titles[$i];
            }
        }

        return $hasil;
    }

    public function tab(string $title, bool $fresh = false): ?RkaTab
    {
        if (! $fresh && array_key_exists($title, $this->cache)) {
            return $this->cache[$title];
        }
        try {
            $values = $this->sheets->get($this->id(), SheetsService::quoteTab($title).'!A1:BZ2000', 'UNFORMATTED_VALUE');
        } catch (GoogleServiceException $e) {
            if ($e->getCode() === 400) { // tab tidak ada
                return $this->cache[$title] = null;
            }
            throw $e;
        }
        $tab = RkaTab::fromValues($title, $values);

        return $this->cache[$title] = $tab->isValid() ? $tab : null;
    }

    /** @return array<int, array<string,mixed>> */
    public function search(string $q, DateTimeInterface $tanggal): array
    {
        $hasil = [];
        foreach ($this->candidateTabs($tanggal) as $title) {
            $tab = $this->tab($title);
            if ($tab) {
                array_push($hasil, ...$tab->search($q));
            }
        }

        return $hasil;
    }

    /** Cari kode di tab kandidat; utamakan tab yang bisa ditulisi. */
    public function findKode(string $kode, DateTimeInterface $tanggal, ?string $preferTab = null): ?array
    {
        $tabs = $this->candidateTabs($tanggal);
        if ($preferTab) {
            $tabs = array_values(array_unique(array_merge([$preferTab], $tabs)));
        }
        $cadangan = null;
        foreach ($tabs as $title) {
            $tab = $this->tab($title);
            if (! $tab) {
                continue;
            }
            $rows = $tab->rowsForKode($kode);
            if (! $rows) {
                continue;
            }
            $s = $tab->summary($rows);
            if ($tab->isWritable()) {
                return $s;
            }
            $cadangan ??= $s;
        }

        return $cadangan;
    }

    /** @param array<string, mixed> $cells A1 => nilai (USER_ENTERED) */
    public function write(string $tabTitle, array $cells, ?int $minCols = null): void
    {
        if ($minCols) {
            // Kolom slot baru di kanan: tambah kolom grid bila belum cukup.
            $this->sheets->ensureColumns($this->id(), $tabTitle, $minCols);
        }
        $data = [];
        foreach ($cells as $a1 => $v) {
            $data[SheetsService::quoteTab($tabTitle).'!'.$a1] = [[$v]];
        }
        $this->sheets->batchWrite($this->id(), $data);
        unset($this->cache[$tabTitle]);
    }
}
