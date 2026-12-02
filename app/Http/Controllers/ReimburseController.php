<?php

namespace App\Http\Controllers;

use App\Models\Pengajuan;
use App\Models\Rekening;
use App\Services\Reimburse\NotaReader;
use App\Support\Rupiah;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pengajuan reimburse dari kuitansi / nota / LPJ: form FPA dibuat dari nol, lampiran digabung
 * di belakangnya, lalu diproses seperti pengajuan biasa (sheet Nomor Pengajuan & RKA).
 */
class ReimburseController extends Controller
{
    public function create(): View
    {
        return view('reimburse.create', [
            'rekeningTujuan' => Schema::hasTable('rekenings') ? Rekening::query()->orderBy('nama')->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'untuk' => ['required', 'string', 'max:180'],
            'bank' => ['required', 'string', 'max:60'],
            'rekening_nama' => ['required', 'string', 'max:120'],
            'rekening_nomor' => ['required', 'string', 'max:60'],
            'sumber_dana' => ['required', Rule::in(config('bendahara.sumber_dana'))],
            'ttd_direktur' => ['nullable', 'boolean'],
            'berkas' => ['required', 'array', 'min:1', 'max:20'],
            'berkas.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:20480'],
        ], [
            'berkas.required' => 'Lampirkan kuitansi / nota / LPJ yang akan di-reimburse.',
            'berkas.*.mimes' => 'Lampiran harus PDF, JPG, atau PNG.',
        ], ['untuk' => 'keperluan reimburse']);

        $perihal = self::perihal($data['untuk']);
        $catatan = [];

        $p = DB::transaction(function () use ($request, $data, $perihal, &$catatan) {
            $p = Pengajuan::create([
                'user_id' => $request->user()->id,
                'mode' => 'reimburse',
                'tanggal' => Carbon::today(),
                'diperlukan_tanggal' => Carbon::tomorrow(),
                'permintaan_dari' => config('bendahara.reimburse.permintaan_dari', 'SMP SMK'),
                'digunakan_untuk' => $perihal,
                'alasan_kebutuhan' => 'Anggaran Untuk '.$perihal,
                'sumber_dana' => $data['sumber_dana'],
                'bank' => trim($data['bank']),
                'rekening_nama' => trim($data['rekening_nama']),
                'rekening_nomor' => trim($data['rekening_nomor']),
                'rka_mode' => $data['sumber_dana'] === 'Titipan' ? 'non_rka' : 'rka',
                'ttd_ketiga' => ($data['ttd_direktur'] ?? false) ? 'direktur' : 'auto',
            ]);

            $files = [];
            $total = 0;
            $urutan = 0;
            $berkas = $request->file('berkas');
            foreach ($berkas as $f) {
                $nama = $f->getClientOriginalName();
                $aman = preg_replace('/[^A-Za-z0-9._-]+/', '_', $nama);
                $path = $f->storeAs("pengajuan/{$p->id}/lampiran", uniqid().'_'.$aman, 'local');
                $files[] = ['path' => $path, 'name' => $nama];

                $baca = NotaReader::baca(Storage::disk('local')->path($path));
                $harga = (int) ($baca['total'] ?? 0);
                $total += $harga;
                $p->items()->create([
                    'urutan' => ++$urutan,
                    'jenis' => count($berkas) === 1 ? $perihal : $perihal.' ('.$urutan.')',
                    'spesifikasi' => pathinfo($nama, PATHINFO_FILENAME),
                    'volume' => 1,
                    'satuan' => 'paket',
                    'harga' => $harga,
                    'jumlah' => $harga,
                ]);
                if ($baca['total']) {
                    $catatan[] = "{$nama}: terbaca {$baca['sumber']} → ".Rupiah::format($harga).'.';
                } elseif ($baca['teks']) {
                    $catatan[] = "{$nama}: total tidak ditemukan di teks nota; isi harganya manual.";
                } else {
                    $catatan[] = "{$nama}: gambar / hasil scan, total tidak bisa dibaca otomatis; isi harganya manual.";
                }
            }
            $p->lampiran_files = $files;
            $p->total = $total;
            $p->save();

            return $p;
        });

        $catatan[] = 'Rapikan rincian bila perlu: satu baris per item, atau kelompokkan per jenis (konsumsi, transportasi, materai, dst.). Jumlah semua baris harus sama dengan total lampiran.';

        return redirect()->route('pengajuan.edit', $p)
            ->with('success', 'Draft reimburse dibuat. Periksa rincian dan kode RKA, lalu simpan.')
            ->with('catatan', $catatan);
    }

    /** "pembelian vitamin c" → "Reimburse Pembelian Vitamin C" (kata "Reimburse" tidak dobel). */
    public static function perihal(string $untuk): string
    {
        $untuk = trim(preg_replace('/\s+/u', ' ', $untuk));
        $untuk = preg_replace('/^reimburse(ment)?\s+/i', '', $untuk);
        if ($untuk !== '' && mb_strtolower($untuk) === $untuk) {
            $untuk = mb_convert_case($untuk, MB_CASE_TITLE);
        }

        return 'Reimburse '.$untuk;
    }
}
