<?php

namespace App\Http\Controllers;

use App\Models\Pengajuan;
use App\Models\Rekening;
use App\Services\Google\DriveService;
use App\Services\Reimburse\NotaParser;
use App\Services\Reimburse\NotaReader;
use App\Support\Lampiran;
use App\Support\Rupiah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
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
    /** Naikkan bila NotaParser berubah, supaya hasil baca lama di cache tidak dipakai. */
    private const VERSI_BACA = 1;

    /** Lebih dari ini, baris biaya & diskon dilebur ke barangnya supaya muat di form. */
    private const MAKS_BARIS = 10;

    public function __construct(private DriveService $drive)
    {
    }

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
            'keterangan' => 'Dari kuitansi, nota (mis. Shopee), atau LPJ. Aplikasi membuat Form Pengajuan Dana dari nol, menggabungkan lampirannya di belakang form, dan mengisi keperluan, rincian, serta totalnya dari isi nota. Periksa dan betulkan bila ada yang salah baca.',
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
            'keterangan' => 'Dari nota tagihan / invoice yang masuk (vendor, laundry, service, dll.). Aplikasi membuat Form Pengajuan Dana dari nol, menggabungkan notanya di belakang form, dan mengisi keperluan, rincian, serta totalnya dari isi nota. Periksa dan betulkan bila ada yang salah baca.',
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
            'untuk' => ['nullable', 'string', 'max:180'],
            'bank' => ['nullable', 'string', 'max:60'],
            'rekening_nama' => ['nullable', 'string', 'max:120'],
            'rekening_nomor' => ['nullable', 'string', 'max:60'],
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

        // Nota dibaca sebelum transaksi (OCR bisa beberapa detik). Biasanya sudah ada di cache dari halaman unggah.
        $berkas = array_values($request->file('berkas'));
        $bacaan = array_map(fn ($f) => $this->bacaNota($f), $berkas);
        $catatan = [];
        $items = $this->susunItem($berkas, $bacaan, $catatan);

        $untuk = trim((string) ($data['untuk'] ?? '')) ?: self::tebakPerihal($bacaan)
            ?: str_replace('_', ' ', pathinfo($berkas[0]->getClientOriginalName(), PATHINFO_FILENAME));
        $perihal = $jenis === 'tagihan' ? self::perihalTagihan($untuk) : self::perihal($untuk);

        $rek = ['bank' => trim((string) ($data['bank'] ?? '')), 'rekening_nama' => trim((string) ($data['rekening_nama'] ?? '')),
            'rekening_nomor' => trim((string) ($data['rekening_nomor'] ?? ''))];
        if (implode('', $rek) === '' && ($tebak = $this->tebakRekening($bacaan, $jenis))) {
            $catatan[] = 'Rekening diisi otomatis: '.$tebak['bank'].' '.$tebak['rekening_nomor'].' a.n '.$tebak['rekening_nama'].' ('.$tebak['sumber'].'). Pastikan benar.';
            $rek = array_intersect_key($tebak, $rek);
        } elseif (in_array('', $rek, true)) {
            $catatan[] = 'Rekening tujuan belum lengkap; isi di bawah.';
        }

        $p = DB::transaction(function () use ($request, $data, $perihal, $jenis, $berkas, $items, $rek) {
            $p = Pengajuan::create([
                'user_id' => $request->user()->id,
                'mode' => $jenis,
                'tanggal' => Carbon::today(),
                'diperlukan_tanggal' => Carbon::tomorrow(),
                'permintaan_dari' => config('bendahara.reimburse.permintaan_dari', 'SMP SMK'),
                'digunakan_untuk' => $perihal,
                'alasan_kebutuhan' => 'Anggaran Untuk '.$perihal,
                'sumber_dana' => $data['sumber_dana'],
                'bank' => $rek['bank'],
                'rekening_nama' => $rek['rekening_nama'],
                'rekening_nomor' => $rek['rekening_nomor'],
                'rka_mode' => $data['sumber_dana'] === 'Titipan' ? 'non_rka' : 'rka',
                'ttd_ketiga' => ($data['ttd_direktur'] ?? false) ? 'direktur' : 'auto',
            ]);

            $files = [];
            foreach ($berkas as $f) {
                $nama = $f->getClientOriginalName();
                $aman = preg_replace('/[^A-Za-z0-9._-]+/', '_', $nama);
                $files[] = ['path' => $f->storeAs("pengajuan/{$p->id}/lampiran", uniqid().'_'.$aman, 'local'), 'name' => $nama];
            }
            foreach ($items as $n => $i) {
                $p->items()->create([
                    'urutan' => $n + 1,
                    'jenis' => $i['jenis'] !== '' ? $i['jenis'] : $perihal,
                    'spesifikasi' => $i['spesifikasi'],
                    'volume' => $i['volume'],
                    'satuan' => $i['satuan'],
                    'harga' => $i['harga'],
                    'jumlah' => (int) round($i['volume'] * $i['harga']),
                ]);
            }
            $p->lampiran_files = $files;
            // Lampiran tambahan (mis. foto barang, surat jalan) setelah nota.
            Lampiran::simpan($p, $request->file('lampiran'), [], $request->input('lampiran_tautan'));
            $p->total = NotaParser::jumlah($items);
            $p->save();

            return $p;
        });

        $catatan[] = 'Isian ini hasil baca otomatis. Cocokkan rincian dan total dengan notanya, lalu pilih kode RKA.';

        return redirect()->route('pengajuan.edit', $p)
            ->with('success', $teks['draft'])
            ->with('catatan', $catatan);
    }

    /** Dipanggil halaman unggah per file: hasil baca untuk mengisi keperluan, rekening, dan pratinjau. */
    public function baca(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:20480'],
            'jenis' => ['required', Rule::in(array_keys(self::JENIS))],
        ]);
        $r = $this->bacaNota($request->file('file'));

        return response()->json([
            'terbaca' => $r['terbaca'],
            'lpj' => $r['jenis'] === 'lpj',
            'total' => $r['total'],
            'perihal' => $r['perihal'],
            'barang' => array_values(array_unique(array_filter(array_map(fn ($i) => empty($i['biaya']) ? NotaParser::namaPendek($i['jenis']) : '', $r['items'])))),
            'items' => $r['items'],
            'rekening' => $this->tebakRekening([$r], $request->input('jenis')),
            'galat' => $r['galat'] ? self::pesanGalat($r['galat']) : null,
        ]);
    }

    /** Baca satu nota; hasilnya disimpan sebentar supaya tidak di-OCR dua kali (unggah lalu simpan). */
    private function bacaNota(UploadedFile $f): array
    {
        $kunci = 'nota:'.self::VERSI_BACA.':'.sha1_file($f->getRealPath());
        if ($ada = Cache::get($kunci)) {
            return $ada;
        }
        @set_time_limit(300);
        // Ekstensi dipakai pembaca untuk mengenali jenis file; file unggahan sementara tidak punya ekstensi.
        $tmp = tempnam(sys_get_temp_dir(), 'nota');
        $path = $tmp.'.'.strtolower($f->guessExtension() ?: $f->getClientOriginalExtension());
        copy($f->getRealPath(), $path);
        try {
            $r = NotaReader::baca($path, fn (string $file, string $mime) => $this->drive->ocr($file, $mime));
        } finally {
            @unlink($path);
            @unlink($tmp);
        }
        if ($r['galat']) {
            report(new \RuntimeException('Baca nota: '.$r['galat']));
        } else {
            Cache::put($kunci, $r, now()->addDay());
        }

        return $r;
    }

    /**
     * Gabungkan baris semua nota. Bila terlalu panjang, biaya & diskon tiap nota dilebur ke barangnya.
     *
     * @param  UploadedFile[]  $berkas
     * @param  string[]  $catatan
     */
    private function susunItem(array $berkas, array $bacaan, array &$catatan): array
    {
        $perNota = [];
        foreach ($bacaan as $n => $r) {
            $nama = $berkas[$n]->getClientOriginalName();
            if ($r['terbaca']) {
                $perNota[] = $r['items'];
                $catatan[] = "{$nama}: terbaca total ".Rupiah::format($r['total']).($r['catatan'] ? ' ('.implode('; ', $r['catatan']).')' : '').'.';
            } else {
                $perNota[] = [['jenis' => '', 'spesifikasi' => pathinfo($nama, PATHINFO_FILENAME), 'volume' => 1, 'satuan' => 'paket', 'harga' => 0]];
                $catatan[] = "{$nama}: ".($r['galat'] ? self::pesanGalat($r['galat']) : 'isi nota tidak terbaca').'; isi harganya manual.';
            }
        }
        if (array_sum(array_map('count', $perNota)) > self::MAKS_BARIS) {
            $perNota = array_map([NotaParser::class, 'ringkas'], $perNota);
        }

        return array_merge(...$perNota);
    }

    private static function tebakPerihal(array $bacaan): string
    {
        foreach ($bacaan as $r) {
            if ($r['jenis'] === 'lpj' && $r['perihal'] !== '') {
                return $r['perihal'];
            }
        }

        return count($bacaan) === 1 ? $bacaan[0]['perihal'] : NotaParser::perihalDariItem(array_merge(...array_column($bacaan, 'items')));
    }

    /**
     * Tagihan: rekening yang tercetak di nota, atau rekening tersimpan milik vendornya.
     * Reimburse: penanggung jawab LPJ, atau rekening bendahara (rekening toko di nota tidak dipakai).
     *
     * @return array{bank:string, rekening_nomor:string, rekening_nama:string, sumber:string}|null
     */
    private function tebakRekening(array $bacaan, string $jenis): ?array
    {
        $daftar = Schema::hasTable('rekenings') ? Rekening::query()->latest('id')->get() : collect();
        foreach ($bacaan as $r) {
            if ($jenis === 'tagihan' && $r['rekening']) {
                $ada = $daftar->first(fn ($x) => $x->cocok($r['rekening']['rekening_nomor']));

                return ($ada ? $ada->untukForm() : $r['rekening']) + ['sumber' => 'tertulis di nota'];
            }
            $nama = $jenis === 'tagihan' ? $r['vendor'] : $r['atas_nama'];
            if ($nama !== '' && ($ada = $daftar->first(fn ($x) => self::namaSama($x->nama, $nama)))) {
                return $ada->untukForm() + ['sumber' => $jenis === 'tagihan' ? 'vendor di nota' : 'penanggung jawab LPJ'];
            }
        }
        if ($jenis === 'tagihan') {
            return null; // jangan menebak rekening vendor
        }
        if ($bendahara = $daftar->first(fn ($x) => strcasecmp((string) $x->keterangan, 'Bendahara') === 0)) {
            return $bendahara->untukForm() + ['sumber' => 'rekening bendahara'];
        }
        $lama = Pengajuan::query()->where('mode', 'reimburse')->where('rekening_nomor', '!=', '')->latest('id')->first();

        return $lama ? ['bank' => $lama->bank, 'rekening_nomor' => $lama->rekening_nomor, 'rekening_nama' => $lama->rekening_nama, 'sumber' => 'sama dengan reimburse terakhir'] : null;
    }

    /** Nama sama bila semua kata nama yang lebih pendek (minimal dua kata) ada di nama yang lain, kecuali PT/CV. */
    public static function namaSama(string $a, string $b): bool
    {
        $kata = fn (string $s) => array_values(array_diff(preg_split('/[^\p{L}\d]+/u', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY), ['pt', 'cv', 'ud', 'toko']));
        [$x, $y] = [$kata($a), $kata($b)];
        if (count($x) > count($y)) {
            [$x, $y] = [$y, $x];
        }

        return $x !== [] && ($x === $y || (count($x) >= 2 && ! array_diff($x, $y)));
    }

    private static function pesanGalat(string $e): string
    {
        return match (true) {
            (bool) preg_match('/belum terhubung|refresh token|login ulang/i', $e) => 'foto/scan belum bisa dibaca karena akun Google perlu login ulang',
            (bool) preg_match('/could not resolve|timed out|timeout|connection|cURL error/i', $e) => 'foto/scan belum bisa dibaca karena tidak ada koneksi internet',
            default => 'foto/scan gagal dibaca',
        };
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
