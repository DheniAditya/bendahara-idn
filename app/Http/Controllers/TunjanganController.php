<?php

namespace App\Http\Controllers;

use App\Models\Pengajuan;
use App\Services\Tunjangan\TunjanganForm;
use App\Support\Lampiran;
use App\Support\Rupiah;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * Pengajuan tunjangan dari Form Tunjangan Yayasan IDN (bukan FPA).
 * Dicatat di sheet Nomor Pengajuan & RKA seperti biasa; form-nya hanya ditempel tanda tangan Kepala Unit.
 */
class TunjanganController extends Controller
{
    public function create(): View
    {
        return view('tunjangan.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'form' => ['required', 'array', 'min:1', 'max:20'],
            'form.*' => ['file', 'mimes:pdf', 'max:20480'],
            'lampiran' => Lampiran::ATURAN,
            'lampiran.*' => Lampiran::ATURAN_FILE,
            'lampiran_tautan' => Lampiran::ATURAN_LINK,
        ], ['form.required' => 'Pilih file PDF form tunjangan.', 'form.*.mimes' => 'Semua file harus PDF.'] + Lampiran::PESAN);
        $lampiran = $request->file('lampiran', []);
        $tautan = trim((string) $request->input('lampiran_tautan'));
        Lampiran::bacaLink($tautan);

        $ids = [];
        $catatan = [];
        foreach ($request->file('form') as $f) {
            try {
                [$p, $c] = $this->baca($f, $request->user()->id);
                $ids[] = $p->id;
                $catatan[$p->id] = $c;
            } catch (Throwable $e) {
                report($e);
                $catatan['gagal'][] = $f->getClientOriginalName().': '.$e->getMessage();
            }
        }

        if (count($ids) === 1 && ($lampiran || $tautan !== '')) {
            $p = Pengajuan::find($ids[0]);
            Lampiran::simpan($p, $lampiran, [], $tautan);
            $p->save();
            $catatan[$ids[0]][] = 'Lampiran ditambahkan di belakang form tunjangan.';
        } elseif ($lampiran || $tautan !== '') {
            $catatan['umum'][] = 'Lampiran yang diunggah bersama beberapa form tidak digabung. Tambahkan lampiran per pengajuan di kolom "Lampiran" tiap baris di bawah.';
        }

        if (count($ids) === 1 && empty($catatan['gagal'])) {
            return redirect()->route('tunjangan.edit', $ids[0])
                ->with('success', 'Form tunjangan terbaca. Periksa datanya dan kode RKA, lalu simpan & proses.')
                ->with('catatan', $catatan[$ids[0]]);
        }
        if (! $ids) {
            return back()->with('error', 'Tidak ada form tunjangan yang bisa dibaca: '.implode(' ', $catatan['gagal'] ?? []));
        }

        return redirect()->route('pengajuan.batch', ['id' => $ids])
            ->with('success', count($ids).' form tunjangan terbaca. Pilih kode RKA tiap pengajuan, lalu proses sekaligus.')
            ->with('batch_catatan', $catatan);
    }

    public function edit(Pengajuan $pengajuan): View
    {
        abort_unless($pengajuan->mode === 'tunjangan', 404);

        return view('tunjangan.edit', ['p' => $pengajuan->load('items')]);
    }

    public function update(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        abort_unless($pengajuan->mode === 'tunjangan', 404);
        $request->merge(['nominal' => Rupiah::parse($request->input('nominal', 0))]);
        $data = $request->validate([
            'jenis' => ['required', 'string', 'max:60'],
            'nama' => ['required', 'string', 'max:120'],
            'digunakan_untuk' => ['required', 'string', 'max:200'],
            'bank' => ['required', 'string', 'max:60'],
            'rekening_nomor' => ['required', 'string', 'max:60'],
            'nominal' => ['required', 'integer', 'min:1'],
            'sumber_dana' => ['required', Rule::in(config('bendahara.sumber_dana'))],
            'rka_mode' => ['required', Rule::in(['rka', 'non_rka'])],
            'rka_kode' => ['nullable', 'string', 'max:60'],
            'lampiran' => Lampiran::ATURAN,
            'lampiran.*' => Lampiran::ATURAN_FILE,
            'hapus_lampiran' => ['nullable', 'array'],
            'lampiran_tautan' => Lampiran::ATURAN_LINK,
        ], Lampiran::PESAN, ['digunakan_untuk' => 'perihal', 'nama' => 'nama pemohon']);

        DB::transaction(function () use ($pengajuan, $data, $request) {
            $p = $pengajuan;
            $kodeLama = [$p->rka_mode, $p->rka_kode];
            $p->fill([
                'digunakan_untuk' => trim($data['digunakan_untuk']),
                'bank' => trim($data['bank']),
                'rekening_nama' => trim($data['nama']),
                'rekening_nomor' => trim($data['rekening_nomor']),
                'sumber_dana' => $data['sumber_dana'],
                'rka_mode' => $data['sumber_dana'] === 'Titipan' ? 'non_rka' : $data['rka_mode'],
            ]);
            $p->rka_kode = $p->rka_mode === 'non_rka' ? null : (trim((string) $data['rka_kode']) ?: null);
            if (! $p->processed_rka_at && $kodeLama !== [$p->rka_mode, $p->rka_kode]) {
                $p->rka_row = $p->rka_tab = null;
                $p->rka_pagu = $p->rka_terpakai = $p->rka_sisa = null;
                $p->rka_status = null;
            }
            $meta = $p->meta ?? [];
            $meta['tunjangan'] = array_merge($meta['tunjangan'] ?? [], ['jenis' => $data['jenis'], 'nama' => trim($data['nama'])]);
            $p->meta = $meta;
            $p->total = $data['nominal'];
            Lampiran::simpan($p, $request->file('lampiran'), (array) $request->input('hapus_lampiran', []), $request->input('lampiran_tautan'));
            $p->save();
            $this->isiRincian($p, $data['jenis'], $data['nominal']);
        });

        $pesan = 'Data tunjangan disimpan.';
        if ($pengajuan->processed_sheet_at) {
            $pesan .= ' Pengajuan ini sudah diproses: perubahan tidak otomatis mengubah sheet / RKA.';
        }

        return redirect()->route('pengajuan.show', $pengajuan)->with('success', $pesan);
    }

    /**
     * Baca satu form tunjangan menjadi draft pengajuan.
     *
     * @return array{0: Pengajuan, 1: string[]}
     */
    private function baca(UploadedFile $file, int $userId): array
    {
        $catatan = [];
        $p = DB::transaction(function () use ($file, $userId, &$catatan) {
            $namaAsli = $file->getClientOriginalName();
            if (! preg_match('/\.pdf$/i', $namaAsli)) {
                $namaAsli .= '.pdf';
            }
            $p = Pengajuan::create([
                'user_id' => $userId,
                'mode' => 'tunjangan',
                'tanggal' => Carbon::today(),
                'diperlukan_tanggal' => Carbon::tomorrow(),
                'permintaan_dari' => 'Tunjangan',
                'digunakan_untuk' => '',
                'sumber_dana' => config('bendahara.tunjangan.sumber_dana', 'SPP'),
                'bank' => '',
                'rekening_nama' => '',
                'rekening_nomor' => '',
                'rka_mode' => 'rka',
                'ttd_ketiga' => 'none',
            ]);
            $p->sumber_pdf_path = $file->storeAs("pengajuan/{$p->id}/sumber", 'form-tunjangan.pdf', 'local');

            $form = TunjanganForm::fromFile(Storage::disk('local')->path($p->sumber_pdf_path));
            if (! $form->adalahTunjangan()) {
                throw new RuntimeException('bukan Form Tunjangan Yayasan IDN (judul "FORM TUNJANGAN" tidak ditemukan). Untuk form FPA pakai "Proses form PDF masuk".');
            }
            $d = $form->data();
            $catatan = $d['_warnings'];

            $p->fill([
                'digunakan_untuk' => $d['judul'],
                'bank' => $d['bank'],
                'rekening_nama' => $d['nama'],
                'rekening_nomor' => $d['rekening_nomor'],
                'total' => $d['nominal'],
            ]);
            $p->meta = ['nama_asli' => $namaAsli, 'tunjangan' => array_diff_key($d, ['_warnings' => 1])];
            $p->save();
            $this->isiRincian($p, $d['jenis'], $d['nominal']);

            return $p;
        });

        return [$p, $catatan];
    }

    /** Satu baris rincian (dipakai sheet & laporan); form tunjangan sendiri tidak diubah. */
    private function isiRincian(Pengajuan $p, string $jenis, int $nominal): void
    {
        $p->items()->delete();
        $p->items()->create([
            'urutan' => 1,
            'jenis' => 'Tunjangan '.$jenis,
            'spesifikasi' => 'a.n '.($p->rekening_nama ?: '-'),
            'volume' => 1,
            'satuan' => 'orang',
            'harga' => $nominal,
            'jumlah' => $nominal,
        ]);
    }

    /** Nama kegiatan RKA yang dicari untuk saran kode. */
    public static function cariRka(string $jenis): string
    {
        $map = config('bendahara.tunjangan.rka', []);

        return $map[$jenis] ?? ($map['default'] ?? 'Tunjangan Lainnya');
    }
}
