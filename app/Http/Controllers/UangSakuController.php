<?php

namespace App\Http\Controllers;

use App\Models\Pengajuan;
use App\Services\UangSaku\KuitansiParser;
use App\Support\Lampiran;
use App\Support\Rupiah;
use App\Support\TanggalIndonesia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

/**
 * Form Pengajuan Tarik Uang Saku dari kuitansi simpanan wajib siswa.
 * Hasilnya pengajuan biasa (sumber Titipan, Non RKA, rekening BSI Deni) dengan kuitansi sebagai lampiran;
 * nomor & sheet Nomor Pengajuan diisi lewat tombol Proses seperti pengajuan lain.
 */
class UangSakuController extends Controller
{
    public function create(): View
    {
        return view('uang-saku.create', [
            'terakhir' => Pengajuan::where('mode', 'uang_saku')->latest()->limit(5)->get(),
        ]);
    }

    public function store(Request $request, KuitansiParser $parser): RedirectResponse
    {
        $request->validate(
            ['kuitansi' => ['required', 'array', 'min:1'], 'kuitansi.*' => ['file', 'mimes:pdf', 'max:20480'],
                'lampiran' => Lampiran::ATURAN, 'lampiran.*' => Lampiran::ATURAN_FILE, 'lampiran_tautan' => Lampiran::ATURAN_LINK],
            ['kuitansi.required' => 'Pilih file PDF kuitansi.'] + Lampiran::PESAN,
        );
        Lampiran::bacaLink($request->input('lampiran_tautan')); // cek format link sebelum kuitansi dibaca

        // Baca semua kuitansi (urutan = urutan file yang dipilih).
        $files = [];
        $kuitansi = [];
        $catatan = [];
        $tmp = 'uang-saku/'.now()->format('Ymd-His').'-'.uniqid();
        foreach ($request->file('kuitansi') as $f) {
            $nama = $f->getClientOriginalName();
            $rel = $f->storeAs($tmp, preg_replace('/[^A-Za-z0-9._-]+/', '_', $nama), 'local');
            try {
                $isi = $parser->parseFile(Storage::disk('local')->path($rel));
            } catch (Throwable $e) {
                report($e);
                $isi = [];
            }
            if (! $isi) {
                $catatan[] = "\"{$nama}\" tidak berisi kuitansi yang terbaca; dilewati.";
                Storage::disk('local')->delete($rel);

                continue;
            }
            $files[] = ['rel' => $rel, 'name' => $nama];
            foreach ($isi as $k) {
                $kuitansi[] = $k + ['file' => $nama];
            }
        }
        if (! $kuitansi) {
            Storage::disk('local')->deleteDirectory($tmp);

            return back()->with('error', 'Tidak ada kuitansi yang terbaca.')->with('catatan', $catatan);
        }

        $catatan = array_merge($catatan, self::periksa($kuitansi));

        $tanggalList = array_filter(array_column($kuitansi, 'tanggal'));
        $tanggal = $tanggalList ? Carbon::parse(max($tanggalList)) : Carbon::today();
        if (count(array_unique($tanggalList)) > 1) {
            $catatan[] = 'Tanggal kuitansi berbeda-beda ('.implode(', ', array_unique($tanggalList)).'); dipakai yang terakhir.';
        }
        $perihal = 'Tarik Uang Saku '.TanggalIndonesia::panjang($tanggal);
        if ($lama = Pengajuan::where('digunakan_untuk', $perihal)->first()) {
            $catatan[] = "Pengajuan \"{$perihal}\" sudah ada di aplikasi".($lama->nomor ? " ({$lama->nomor})" : '').'. Periksa supaya tidak dobel.';
        }

        $cfg = config('bendahara.uang_saku');
        $p = DB::transaction(function () use ($request, $kuitansi, $files, $tanggal, $perihal, $cfg, $tmp) {
            $p = Pengajuan::create([
                'user_id' => $request->user()->id,
                'mode' => 'uang_saku',
                'tanggal' => $tanggal,
                'diperlukan_tanggal' => $tanggal->copy()->addDay(),
                'permintaan_dari' => 'SMP SMK',
                'digunakan_untuk' => $perihal,
                'alasan_kebutuhan' => 'Anggaran Untuk '.$perihal,
                'sumber_dana' => $cfg['sumber_dana'],
                'bank' => $cfg['bank'],
                'rekening_nama' => $cfg['rekening_nama'],
                'rekening_nomor' => $cfg['rekening_nomor'],
                'rka_mode' => 'non_rka',
                'rka_status' => 'non_rka',
                'ttd_ketiga' => 'none',
            ]);

            $total = 0;
            foreach ($kuitansi as $n => $k) {
                $p->items()->create([
                    'urutan' => $n + 1,
                    'jenis' => 'Uang Saku',
                    'spesifikasi' => "Dari rekening simpanan wajib\nMSS a.n ".KuitansiParser::namaPendek($k['nama']),
                    'volume' => 1,
                    'satuan' => 'siswa',
                    'harga' => $k['jumlah'],
                    'jumlah' => $k['jumlah'],
                ]);
                $total += $k['jumlah'];
            }

            // Pindahkan kuitansi ke folder pengajuan sebagai lampiran (urutan sama dengan baris form).
            $lampiran = [];
            foreach ($files as $f) {
                $baru = "pengajuan/{$p->id}/lampiran/".basename($f['rel']);
                Storage::disk('local')->move($f['rel'], $baru);
                $lampiran[] = ['path' => $baru, 'name' => $f['name']];
            }
            Storage::disk('local')->deleteDirectory($tmp);

            // Lampiran tambahan dari pengguna, setelah kuitansi.
            $p->lampiran_files = $lampiran;
            Lampiran::simpan($p, $request->file('lampiran'), [], $request->input('lampiran_tautan'));
            $p->forceFill([
                'total' => $total,
                'lampiran_files' => $p->lampiran_files,
                'meta' => ['kuitansi' => array_map(fn ($k) => [
                    'nomor' => $k['nomor'], 'tanggal' => $k['tanggal'], 'nama' => $k['nama'],
                    'nama_form' => KuitansiParser::namaPendek($k['nama']), 'jumlah' => $k['jumlah'],
                    'kode_produk' => $k['kode_produk'], 'jenis' => $k['jenis'], 'file' => $k['file'],
                ], $kuitansi)],
            ])->save();

            return $p;
        });

        return redirect()->route('pengajuan.show', $p)
            ->with('success', count($kuitansi).' kuitansi terbaca, total '.Rupiah::format($p->total).'. Periksa lalu tekan "Proses".')
            ->with('catatan', $catatan);
    }

    /** Pemeriksaan kuitansi: produk, jenis transaksi, ganda, ejaan Muhammad. */
    public static function periksa(array $kuitansi): array
    {
        $c = [];
        $nomor = [];
        $namaJumlah = [];
        foreach ($kuitansi as $k) {
            if ($k['kode_produk'] !== 'SIMPANAN WAJIB') {
                $c[] = "Kuitansi {$k['nomor']} ({$k['nama']}): kode produk {$k['kode_produk']}, bukan SIMPANAN WAJIB.";
            }
            if ($k['jenis'] === 'setoran') {
                $c[] = "Kuitansi {$k['nomor']} ({$k['nama']}) tertulis SETORAN, bukan pengambilan. Pastikan memang ikut ditarik.";
            } elseif ($k['jenis'] === 'lain') {
                $c[] = "Kuitansi {$k['nomor']} ({$k['nama']}): keterangan transaksi tidak jelas (\"{$k['keterangan']}\").";
            }
            if (isset($nomor[$k['nomor']])) {
                $c[] = "Kuitansi {$k['nomor']} terunggah lebih dari sekali.";
            }
            $nomor[$k['nomor']] = true;
            $kunci = mb_strtolower($k['nama']).'|'.$k['jumlah'];
            if (isset($namaJumlah[$kunci]) && $namaJumlah[$kunci] !== $k['nomor']) {
                $c[] = "{$k['nama']} punya dua kuitansi dengan jumlah sama (".Rupiah::format($k['jumlah']).'). Periksa kemungkinan ganda.';
            }
            $namaJumlah[$kunci] = $k['nomor'];
            $kata = preg_split('/\s+/', trim($k['nama']));
            if (KuitansiParser::awalanMuhammad($kata[0] ?? '') && count($kata) > 1) {
                $c[] = "{$k['nama']} ditulis \"".KuitansiParser::namaPendek($k['nama']).'" (awalan '.$kata[0].' dilewati).';
            }
        }

        return $c;
    }
}
