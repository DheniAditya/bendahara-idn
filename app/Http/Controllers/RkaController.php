<?php

namespace App\Http\Controllers;

use App\Services\Pengajuan\RkaRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class RkaController extends Controller
{
    public function __construct(private RkaRepository $rka)
    {
    }

    /** GET /rka/cari?q=...&tanggal=YYYY-MM-DD */
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        $tanggal = $this->tanggal($request);

        // Kode lengkap/potongan kode (mis. "XI/041") dicari langsung.
        if (preg_match('~^(RKA/)?[\w-]+/~i', $q) || preg_match('~^[IVX]+/\d+$~i', $q)) {
            $hasil = array_values(array_filter(
                $this->rka->search($q, $tanggal),
                fn ($r) => stripos($r['kode'], $q) !== false,
            ));
        } else {
            $hasil = $this->rka->search($q, $tanggal);
        }

        return response()->json([
            'tabs' => $this->rka->candidateTabs($tanggal),
            'results' => $hasil,
        ]);
    }

    /** GET /rka/kode?kode=...&tanggal=...&tab=... */
    public function kode(Request $request): JsonResponse
    {
        $kode = trim((string) $request->query('kode'));
        if ($kode === '') {
            return response()->json(['message' => 'Kode kosong.'], 422);
        }
        $hasil = $this->rka->findKode($kode, $this->tanggal($request), $request->query('tab'));
        if (! $hasil) {
            return response()->json(['message' => "Kode {$kode} tidak ditemukan di tab bulan ini maupun bulan lalu."], 404);
        }

        return response()->json(['result' => $hasil]);
    }

    private function tanggal(Request $request): Carbon
    {
        try {
            return Carbon::parse((string) $request->query('tanggal', 'today'));
        } catch (\Throwable) {
            return Carbon::today();
        }
    }
}
