<?php

namespace App\Http\Controllers;

use App\Models\Pengajuan;
use App\Models\Rekening;
use App\Services\Reimburse\NotaReader;
use App\Support\Lampiran;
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
 * Pengajuan dari nota / kuitansi / LPJ: form FPA dibuat dari nol, nota digabung di belakangnya,
 * lalu diproses seperti pengajuan biasa (sheet Nomor Pengajuan & RKA). Dua jenis:
 * - reimburse   : uang sudah dikeluarkan, perihal "Reimburse …";
 * - tagihan     : nota tagihan masuk (invoice vendor) yang belum dibayar, perihal tanpa kata "Reimburse".
 */
class ReimburseController extends Controller
{
    /** Teks per jenis. */
    public const JENIS = [
        'reimburse' => [
            'judul' => 'Pengajuan Reimburse',
            'route' => 'reimburse.store',
            'berkas' => 'Kuitansi / nota / LPJ',
            'tanya' => 'Reimburse untuk apa?',
            'awalan' => 'Reimburse',
            'contoh' => 'Pembelian Vitamin C / Pengurusan Perizinan Sekolah',
            'wajib' => 'Lampirkan kuitansi / nota / LPJ yang akan di-reimburse.',
            'atribut' => 'keperluan reimburse',
            'draft' => 'Draft reimburse dibuat. Periksa rincian dan kode RKA, lalu simpan.',
            'tombol' => 'Buat draft reimburse',
            'keterangan' => 'Dari kuitansi, nota (mis. Shopee), atau LPJ. Aplikasi membuat Form Pengajuan Dana dari nol, menggabungkan lampirannya di belakang form, dan membaca total nota PDF otomatis bila bisa.',
        ],
        'tagihan' => [
            'judul' => 'Pengajuan dari Nota Tagihan',
            'route' => 'tagihan.store',
            'berkas' => 'Nota tagihan / invoice',
            'tanya' => 'Tagihan untuk apa?',
            'awalan' => null,
            'contoh' => 'Tagihan Laundry Desember / Service AC Asrama',
            'wajib' => 'Lampirkan nota tagihan / invoice yang masuk.',
            'atribut' => 'keperluan tagihan',
            'draft' => 'Draft pengajuan dari nota tagihan dibuat. Periksa rincian dan kode RKA, lalu simpan.',
            'tombol' => 'Buat draft pengajuan',
            'keterangan' => 'Dari nota tagihan / invoice yang masuk (vendor, laundry, service, dll.). Aplikasi membuat Form Pengajuan Dana dari nol, menggabungkan notanya di belakang form, dan membaca total nota PDF otomatis bila bisa.',
        ],
    ];

    public function create(): View
    {
        return $this->halaman('reimburse');
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->simpan($request, 'reimburse');
    }

    public function createTagihan(): View
    {
        return $this->halaman('tagihan');
    }

    public function storeTagihan(Request $request): RedirectResponse
    {
        return $this->simpan($request, 'tagihan');
    }

    private function halaman(string $jenis): View
    {
        return view('reimburse.create', [
            'jenis' => $jenis,
            'teks' => self::JENIS[$jenis],
            'rekeningTujuan' => Schema::hasTable('rekenings') ? Rekening::query()->orderBy('nama')->get() : collect(),
        ]);
    }

    private function simpan(Request $request, string $jenis): RedirectResponse
    {
        $teks = self::JENIS[$jenis];
        $data = $request->validate([
            'untuk' => ['required', 'string', 'max:180'],
            'bank' => ['required', 'string', 'max:60'],
            'rekening_nama' => ['required', 'string', 'max:120'],
            'rekening_nomor' => ['required', 'string', 'max:60'],
            'sumber_dana' => ['required', Rule::in(config('bendahara.sumber_dana'))],
            'ttd_direktur' => ['nullable', 'boolean'],
            'berkas' => ['required', 'array', 'min:1', 'max:20'],
            'berkas.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:20480'],
            'lampiran' => Lampiran::ATURAN,
            'lampiran.*' => Lampiran::ATURAN_FILE,
            'lampiran_tautan' => Lampiran::ATURAN_LINK,
        ], [
            'berkas.required' => $teks['wajib'],
            'berkas.*.mimes' => 'Lampiran harus PDF, JPG, atau PNG.',
        ] + Lampiran::PESAN, ['untuk' => $teks['atribut']]);

        Lampiran::bacaLink($request->input('lampiran_tautan')); // cek format link sebelum draft dibuat
        $perihal = $jenis === 'tagihan' ? self::perihalTagihan($data['untuk']) : self::perihal($data['untuk']);
        $catatan = [];

        $p = DB::transaction(function () use ($request, $data, $perihal, $jenis, &$catatan) {
            $p = Pengajuan::create([
                'user_id' => $request->user()->id,
                'mode' => $jenis,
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
            // Lampiran tambahan (mis. foto barang, surat jalan) setelah nota.
            Lampiran::simpan($p, $request->file('lampiran'), [], $request->input('lampiran_tautan'));
            $p->total = $total;
            $p->save();

            return $p;
        });

        $catatan[] = 'Rapikan rincian bila perlu: satu baris per item, atau kelompokkan per jenis (konsumsi, transportasi, materai, dst.). Jumlah semua baris harus sama dengan total nota.';

        return redirect()->route('pengajuan.edit', $p)
            ->with('success', $teks['draft'])
            ->with('catatan', $catatan);
    }

    /** "tagihan laundry desember" → "Tagihan Laundry Desember"; kata "Reimburse" di depan dibuang. */
    public static function perihalTagihan(string $untuk): string
    {
        $untuk = trim(preg_replace('/\s+/u', ' ', $untuk));
        $untuk = preg_replace('/^reimburse(ment)?\s+/i', '', $untuk);
        if ($untuk !== '' && mb_strtolower($untuk) === $untuk) {
            $untuk = mb_convert_case($untuk, MB_CASE_TITLE);
        }

        return $untuk;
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
