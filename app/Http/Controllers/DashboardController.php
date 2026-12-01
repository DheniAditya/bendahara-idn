<?php

namespace App\Http\Controllers;

use App\Services\Beranda\Antrean;
use App\Services\Pengajuan\SignatureStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class DashboardController extends Controller
{
    public function index(Request $request, SignatureStore $ttd, Antrean $antrean): View
    {
        $filter = Antrean::filter($request->query('status'));

        $status = [];
        foreach (array_keys(config('bendahara.penandatangan')) as $key) {
            $status[$key] = is_file($ttd->dir()."/{$key}.png");
        }

        return view('dashboard', [
            'terbaru' => $antrean->query($filter)->latest()->limit(10)->get(),
            'filter' => $filter,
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
