<?php

namespace App\Http\Controllers;

use App\Models\Pengajuan;
use App\Models\Rekening;
use App\Services\Pengajuan\NomorPengajuanRepository;
use App\Services\Pengajuan\SignatureStore;
use App\Support\RekeningSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** Pengaturan: Tanda Tangan (lihat, ganti, hapus, ambil ulang dari Drive) dan Rekening Tujuan. */
class PengaturanController extends Controller
{
    public function __construct(private SignatureStore $ttd)
    {
    }

    public function tandaTangan(): View
    {
        $daftar = [];
        foreach (config('bendahara.penandatangan') as $key => $info) {
            $file = $this->ttd->dir()."/{$key}.png";
            $ada = is_file($file);
            $daftar[$key] = $info + [
                'ada' => $ada,
                'diubah' => $ada ? filemtime($file) : null,
                'kata_kunci' => $info['kata_kunci'] ?? [],
            ];
        }

        return view('pengaturan.tanda-tangan', ['daftar' => $daftar]);
    }

    public function gambar(string $key): BinaryFileResponse
    {
        $this->cekKunci($key);
        $file = $this->ttd->dir()."/{$key}.png";
        abort_unless(is_file($file), 404);

        return response()->file($file, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store']);
    }

    public function unggah(Request $request, string $key): RedirectResponse
    {
        $this->cekKunci($key);
        $request->validate([
            'gambar' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ], [], ['gambar' => 'gambar tanda tangan']);

        $bytes = file_get_contents($request->file('gambar')->getRealPath());
        $png = $request->boolean('hapus_latar', true) ? SignatureStore::transparent($bytes) : self::kePng($bytes);
        if ($png === null) {
            return back()->with('error', 'Gambar tidak bisa dibaca atau tidak ada goresan tanda tangan yang terdeteksi.');
        }

        File::ensureDirectoryExists($this->ttd->dir());
        file_put_contents($this->ttd->dir()."/{$key}.png", $png);

        return back()->with('success', 'Tanda tangan '.config("bendahara.penandatangan.{$key}.nama").' diganti.');
    }

    public function hapus(string $key): RedirectResponse
    {
        $this->cekKunci($key);
        File::delete($this->ttd->dir()."/{$key}.png");

        return back()->with('success', 'Tanda tangan '.config("bendahara.penandatangan.{$key}.nama").' dihapus dari aplikasi.');
    }

    public function ambilUlang(): RedirectResponse
    {
        try {
            $hasil = $this->ttd->refresh();
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Gagal mengambil tanda tangan dari Drive: '.$e->getMessage());
        }
        $ada = array_filter($hasil);
        $pesan = 'Tanda tangan diperbarui dari Drive: '.($ada ? implode(', ', array_map(fn ($k, $f) => config("bendahara.penandatangan.{$k}.nama")." ({$f})", array_keys($ada), $ada)) : 'tidak ada file yang cocok').'.';

        return back()->with('success', $pesan);
    }

    // ------------------------------------------------------------------ rekening tujuan

    public function rekening(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        if (! Schema::hasTable('rekenings')) {
            return view('pengaturan.rekening', ['belumMigrasi' => true, 'list' => collect(), 'ubah' => null, 'tambah' => false, 'q' => $q,
                'statistik' => [], 'riwayat' => null, 'riwayatList' => collect()]);
        }

        $list = Rekening::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w
                ->where('nama', 'like', "%{$q}%")->orWhere('nomor', 'like', "%{$q}%")
                ->orWhere('bank', 'like', "%{$q}%")->orWhere('keterangan', 'like', "%{$q}%")))
            ->orderBy('nama')->get();

        // Riwayat: semua pengajuan yang ditransfer ke tiap rekening (dicocokkan dari angka nomor rekening).
        $semua = Pengajuan::query()->latest('tanggal')->latest('id')->get();
        $statistik = [];
        foreach ($list as $r) {
            $cocok = $semua->filter(fn ($p) => $r->cocok($p->rekening_nomor));
            $statistik[$r->id] = ['jumlah' => $cocok->count(), 'total' => (int) $cocok->sum('total')];
        }
        $riwayat = $request->query('riwayat') ? Rekening::find($request->query('riwayat')) : null;

        return view('pengaturan.rekening', [
            'belumMigrasi' => false,
            'statistik' => $statistik,
            'riwayat' => $riwayat,
            'riwayatList' => $riwayat ? $semua->filter(fn ($p) => $riwayat->cocok($p->rekening_nomor))->values() : collect(),
            'tambah' => $request->boolean('tambah') || session()->hasOldInput(),
            'list' => $list,
            'ubah' => $request->query('ubah') ? Rekening::find($request->query('ubah')) : null,
            'q' => $q,
        ]);
    }

    public function rekeningSimpan(Request $request, ?Rekening $rekening = null): RedirectResponse
    {
        $data = $request->validate([
            'bank' => ['required', 'string', 'max:50'],
            'nomor' => ['required', 'string', 'max:60'],
            'nama' => ['required', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ], [], ['nomor' => 'nomor rekening', 'nama' => 'atas nama']);
        $data = array_map(fn ($v) => is_string($v) ? trim(preg_replace('/\s+/', ' ', $v)) : $v, $data);

        $ganda = Rekening::query()->where('bank', $data['bank'])->where('nomor', $data['nomor'])
            ->when($rekening?->exists, fn ($w) => $w->whereKeyNot($rekening->id))->first();
        if ($ganda) {
            return back()->withInput()->with('error', "Rekening {$data['bank']} {$data['nomor']} sudah ada di daftar (a.n {$ganda->nama}).");
        }

        $rekening ??= new Rekening;
        $baru = ! $rekening->exists;
        $rekening->fill($data)->save();

        return redirect()->route('pengaturan.rekening')
            ->with('success', 'Rekening '.$rekening->label().($baru ? ' ditambahkan.' : ' diperbarui.'));
    }

    /** Tambahkan semua rekening di sheet Nomor Pengajuan yang belum ada di daftar. Yang sudah ada tidak diubah. */
    public function rekeningImpor(NomorPengajuanRepository $repo): RedirectResponse
    {
        try {
            $hasil = RekeningSheet::kumpulkan($repo->kolomRekening());
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('pengaturan.rekening')->with('error', 'Gagal membaca sheet Nomor Pengajuan: '.$e->getMessage());
        }

        $ada = Rekening::all();
        $baru = array_filter($hasil['rekening'], fn ($r) => ! $ada->contains(fn ($x) => $x->cocok($r['nomor'])));
        DB::transaction(function () use ($baru) {
            foreach ($baru as $r) {
                Rekening::create(['bank' => $r['bank'], 'nomor' => $r['nomor'], 'nama' => $r['nama']]);
            }
        });

        $sudah = count($hasil['rekening']) - count($baru);
        $balik = redirect()->route('pengaturan.rekening')->with('success',
            ($baru ? count($baru).' rekening baru ditambahkan dari sheet Nomor Pengajuan' : 'Tidak ada rekening baru di sheet Nomor Pengajuan').($sudah ? ", {$sudah} sudah ada di daftar." : '.'));

        return $hasil['dilewati'] ? $balik->with('catatan', array_map(fn ($d) => 'Tidak diimpor: '.$d, $hasil['dilewati'])) : $balik;
    }

    public function rekeningHapus(Rekening $rekening): RedirectResponse
    {
        $rekening->delete();

        return redirect()->route('pengaturan.rekening')->with('success', 'Rekening '.$rekening->label().' dihapus dari daftar.');
    }

    private function cekKunci(string $key): void
    {
        abort_unless(array_key_exists($key, config('bendahara.penandatangan')), 404);
    }

    /** Simpan apa adanya sebagai PNG (tanpa menghapus latar). */
    private static function kePng(string $bytes): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return null;
        }
        imagesavealpha($img, true);
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return ob_get_clean();
    }
}
