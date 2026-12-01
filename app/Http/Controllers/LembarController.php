<?php

namespace App\Http\Controllers;

use App\Services\Google\GoogleNotConnectedException;
use App\Services\Google\SheetsService;
use App\Services\Pengajuan\RkaRepository;
use App\Services\Pengajuan\RkaTab;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Throwable;

/** Menampilkan isi spreadsheet Nomor Pengajuan dan RKA (hanya baca). */
class LembarController extends Controller
{
    private const BATAS_TAMPIL = 600;

    public function __construct(private SheetsService $sheets)
    {
    }

    public function nomorPengajuan(Request $request): View
    {
        return $this->tampil($request, [
            'judul' => 'No Pengajuan',
            'keterangan' => 'Isi sheet Nomor Pengajuan, terbaru di atas.',
            'rute' => 'lembar.nomor',
            'id' => config('bendahara.sheets.nomor_pengajuan.id'),
            'tab_bawaan' => fn () => config('bendahara.sheets.nomor_pengajuan.tab'),
            'terbaru_di_atas' => true,
            'tambahan' => fn (string $tab) => [],
        ]);
    }

    public function rka(Request $request, RkaRepository $rka): View
    {
        return $this->tampil($request, [
            'judul' => 'No RKA',
            'keterangan' => 'Isi file RKA per bulan. Pilih tab bulan di bawah.',
            'rute' => 'lembar.rka',
            'id' => config('bendahara.sheets.rka.id'),
            'tab_bawaan' => fn () => $rka->candidateTabs(Carbon::today())[0] ?? null,
            'terbaru_di_atas' => false,
            'tambahan' => fn (string $tab) => ['ringkasan' => self::ringkasanRka($rka->tab($tab))],
        ]);
    }

    private function tampil(Request $request, array $cfg): View
    {
        $data = $cfg + [
            'tabs' => [], 'tab' => null, 'header' => [], 'baris' => [], 'judulAtas' => [],
            'total' => 0, 'terpotong' => false, 'error' => null, 'belumLogin' => false,
            'q' => trim((string) $request->query('q')),
            'ringkasan' => null,
            'link' => 'https://docs.google.com/spreadsheets/d/'.$cfg['id'].'/edit',
        ];

        try {
            $data['tabs'] = $this->sheets->tabTitles($cfg['id']);
            $diminta = is_string($request->query('tab')) ? $request->query('tab') : null;
            $tab = in_array($diminta, $data['tabs'], true) ? $diminta : ($cfg['tab_bawaan']() ?? null);
            $tab = in_array($tab, $data['tabs'], true) ? $tab : ($data['tabs'][0] ?? null);
            $data['tab'] = $tab;

            if ($tab !== null) {
                $values = $this->sheets->get($cfg['id'], SheetsService::quoteTab($tab).'!A1:Z5000');
                $data = array_merge($data, self::susun($values, $data['q'], $cfg['terbaru_di_atas']));
                try {
                    $data = array_merge($data, $cfg['tambahan']($tab));
                } catch (Throwable $e) {
                    report($e); // ringkasan gagal tidak menggagalkan tampilan sheet
                }
            }
        } catch (GoogleNotConnectedException $e) {
            $data['belumLogin'] = true;
        } catch (Throwable $e) {
            report($e);
            $data['error'] = $e->getMessage();
        }

        return view('lembar.show', $data);
    }

    /**
     * Ringkasan satu tab RKA: total pagu, terpakai, sisa, dan kode yang melebihi pagu.
     * Dihitung per kode RKA (semua baris kode yang sama dijumlah).
     */
    public static function ringkasanRka(?RkaTab $tab): ?array
    {
        if ($tab === null || ! $tab->rows) {
            return null;
        }
        $perKode = [];
        foreach ($tab->rows as $r) {
            $k = RkaTab::normKode($r['kode']);
            $perKode[$k] ??= ['kode' => $r['kode'], 'nama' => $r['nama'], 'pagu' => 0, 'terpakai' => 0];
            if ($perKode[$k]['nama'] === '' && $r['nama'] !== '') {
                $perKode[$k]['nama'] = $r['nama'];
            }
            $perKode[$k]['pagu'] += $r['jumlah'];
            $perKode[$k]['terpakai'] += $r['nom1'] + $r['nom2'];
        }
        $pagu = array_sum(array_column($perKode, 'pagu'));
        $terpakai = array_sum(array_column($perKode, 'terpakai'));
        $melebihi = array_values(array_filter($perKode, fn ($k) => $k['terpakai'] > $k['pagu']));
        $belum = count(array_filter($perKode, fn ($k) => $k['terpakai'] === 0));

        return [
            'pagu' => $pagu,
            'terpakai' => $terpakai,
            'sisa' => $pagu - $terpakai,
            'persen' => $pagu > 0 ? min(100, round($terpakai / $pagu * 100)) : 0,
            'jumlah_kode' => count($perKode),
            'belum_dipakai' => $belum,
            'melebihi' => array_map(fn ($k) => $k + ['lebih' => $k['terpakai'] - $k['pagu']], $melebihi),
        ];
    }

    /**
     * Baris header = baris pertama yang berisi minimal 3 sel; baris di atasnya dianggap judul.
     *
     * @return array{header: array, baris: array, judulAtas: array, total: int, terpotong: bool}
     */
    public static function susun(array $values, string $q = '', bool $terbaruDiAtas = false): array
    {
        $isi = fn ($r) => count(array_filter($r, fn ($c) => trim((string) $c) !== ''));
        $hdr = 0;
        foreach ($values as $i => $r) {
            if ($isi($r) >= 3) {
                $hdr = $i;
                break;
            }
        }

        $lebar = 0;
        foreach ($values as $r) {
            for ($c = count($r) - 1; $c >= 0; $c--) {
                if (trim((string) $r[$c]) !== '') {
                    $lebar = max($lebar, $c + 1);
                    break;
                }
            }
        }

        $judulAtas = [];
        foreach (array_slice($values, 0, $hdr) as $r) {
            $teks = trim(implode(' ', array_filter(array_map('trim', array_map('strval', $r)))));
            if ($teks !== '') {
                $judulAtas[] = $teks;
            }
        }

        $header = array_pad(array_slice($values[$hdr] ?? [], 0, $lebar), $lebar, '');
        $baris = [];
        $qKecil = mb_strtolower($q);
        foreach ($values as $i => $r) {
            if ($i <= $hdr || $isi($r) === 0) {
                continue;
            }
            $sel = array_pad(array_map('strval', array_slice($r, 0, $lebar)), $lebar, '');
            if ($q !== '' && ! str_contains(mb_strtolower(implode(' ', $sel)), $qKecil)) {
                continue;
            }
            $baris[] = ['no' => $i + 1, 'sel' => $sel];
        }
        if ($terbaruDiAtas) {
            $baris = array_reverse($baris);
        }
        $total = count($baris);

        return [
            'header' => $header,
            'baris' => array_slice($baris, 0, self::BATAS_TAMPIL),
            'judulAtas' => $judulAtas,
            'total' => $total,
            'terpotong' => $total > self::BATAS_TAMPIL,
        ];
    }
}
