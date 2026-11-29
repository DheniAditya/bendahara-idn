<?php

namespace App\Http\Controllers;

use App\Models\Pengajuan;
use App\Services\Pengajuan\SignatureStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Throwable;

class DashboardController extends Controller
{
    public function index(SignatureStore $ttd): View
    {
        $status = [];
        foreach (array_keys(config('bendahara.penandatangan')) as $key) {
            $status[$key] = is_file($ttd->dir()."/{$key}.png");
        }

        return view('dashboard', [
            'terbaru' => Pengajuan::latest()->limit(8)->get(),
            'jumlahDraft' => Pengajuan::whereNull('processed_sheet_at')->count(),
            'ttd' => $status,
        ]);
    }

    public function refreshSignatures(SignatureStore $ttd): RedirectResponse
    {
        try {
            $hasil = $ttd->refresh();
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Gagal mengambil tanda tangan dari Drive: '.$e->getMessage());
        }
        $ada = array_filter($hasil);
        $pesan = 'Tanda tangan diperbarui: '.($ada ? implode(', ', array_map(fn ($k, $f) => "{$k} ({$f})", array_keys($ada), $ada)) : 'tidak ada yang cocok').'.';

        return back()->with('success', $pesan);
    }
}
