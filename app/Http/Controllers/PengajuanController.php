<?php

namespace App\Http\Controllers;

use App\Contracts\DocumentReader;
use App\Models\Pengajuan;
use App\Services\Pengajuan\PengajuanPdfService;
use App\Services\Pengajuan\PengajuanProcessor;
use App\Support\Lampiran;
use App\Support\Rupiah;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class PengajuanController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $list = Pengajuan::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w
                ->where('digunakan_untuk', 'like', "%{$q}%")
                ->orWhere('nomor', 'like', "%{$q}%")
                ->orWhere('rekening_nama', 'like', "%{$q}%")))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('pengajuan.index', ['list' => $list, 'q' => $q]);
    }

    public function create(Request $request): View
    {
        if ($request->query('mode') === 'dari_pdf') {
            return view('pengajuan.upload');
        }
        $p = new Pengajuan([
            'mode' => $request->query('mode') === 'dari_pdf' ? 'dari_pdf' : 'baru',
            'tanggal' => Carbon::today(),
            'diperlukan_tanggal' => Carbon::tomorrow(),
            'permintaan_dari' => 'SMP SMK',
            'sumber_dana' => 'SPP',
            'rka_mode' => 'rka',
            'ttd_ketiga' => 'auto',
        ]);

        return view('pengajuan.form', ['p' => $p, 'items' => [], 'reader' => app(DocumentReader::class)]);
    }

    public function store(Request $request, DocumentReader $reader): RedirectResponse
    {
        if ($request->input('mode') === 'dari_pdf' && ! $request->has('digunakan_untuk')) {
            return $this->storeFromPdf($request, $reader);
        }
        $p = new Pengajuan(['user_id' => $request->user()->id]);
        $this->save($p, $request, $reader);

        return redirect()->route('pengajuan.show', $p)->with('success', 'Draft pengajuan disimpan. Periksa rencana di bawah lalu tekan "Proses".');
    }

    public function show(Pengajuan $pengajuan, PengajuanProcessor $processor): View
    {
        $pengajuan->load('items');
        $plan = null;
        $planError = null;
        try {
            $plan = $processor->plan($pengajuan);
        } catch (Throwable $e) {
            report($e);
            $planError = $e->getMessage();
        }

        return view('pengajuan.show', ['p' => $pengajuan, 'plan' => $plan, 'planError' => $planError]);
    }

    public function edit(Pengajuan $pengajuan): View|RedirectResponse
    {
        if ($pengajuan->mode === 'tunjangan') {
            return redirect()->route('tunjangan.edit', $pengajuan);
        }
        $items = $pengajuan->items->map(fn ($i) => [
            'jenis' => $i->jenis, 'spesifikasi' => $i->spesifikasi, 'volume' => $i->volume,
            'satuan' => $i->satuan, 'harga' => $i->harga,
        ])->all();

        return view('pengajuan.form', ['p' => $pengajuan, 'items' => $items, 'reader' => app(DocumentReader::class)]);
    }

    public function update(Request $request, Pengajuan $pengajuan, DocumentReader $reader): RedirectResponse
    {
        $this->save($pengajuan, $request, $reader);
        $pesan = 'Perubahan disimpan.';
        if ($pengajuan->processed_sheet_at) {
            $pesan .= ' Pengajuan ini sudah diproses: perubahan tidak otomatis mengubah sheet Nomor Pengajuan / RKA. Buat ulang PDF bila perlu.';
        }

        return redirect()->route('pengajuan.show', $pengajuan)->with('success', $pesan);
    }

    public function destroy(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        // Soft delete: berkas tetap disimpan agar bisa dibatalkan.
        $pengajuan->delete();
        $pesan = 'Pengajuan "'.$pengajuan->digunakan_untuk.'" dihapus (sheet & RKA tidak diubah).';

        // Dihapus dari daftar (mis. Beranda): kembali ke halaman itu; dari halaman detail: ke daftar pengajuan.
        return ($request->boolean('tetap') ? back() : redirect()->route('pengajuan.index'))
            ->with('success', $pesan)
            ->with('undo', route('pengajuan.pulihkan', $pengajuan->id));
    }

    /** Batalkan hapus. */
    public function pulihkan(int $id): RedirectResponse
    {
        $p = Pengajuan::onlyTrashed()->findOrFail($id);
        $p->restore();

        return back()->with('success', 'Pengajuan "'.$p->digunakan_untuk.'" dikembalikan.');
    }

    public function proses(Pengajuan $pengajuan, PengajuanProcessor $processor): RedirectResponse
    {
        $pengajuan->load('items');
        try {
            $catatan = $processor->process($pengajuan);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Proses gagal: '.$e->getMessage());
        }

        $pengajuan->refresh()->load('items');
        try {
            $catatan = array_merge($catatan, $this->generatePdf($pengajuan));
        } catch (Throwable $e) {
            report($e);
            $catatan[] = 'Sheet sudah ditulis, tetapi PDF gagal dibuat: '.$e->getMessage();
        }

        return redirect()->route('pengajuan.show', $pengajuan)
            ->with('success', "Pengajuan diproses dengan nomor {$pengajuan->nomor}.")
            ->with('catatan', $catatan);
    }

    public function buatPdf(Pengajuan $pengajuan): RedirectResponse
    {
        $pengajuan->load('items');
        try {
            $catatan = $this->generatePdf($pengajuan);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'PDF gagal dibuat: '.$e->getMessage());
        }

        return back()->with('success', 'PDF dibuat ulang.')->with('catatan', $catatan);
    }

    public function pdf(Request $request, Pengajuan $pengajuan): BinaryFileResponse|RedirectResponse
    {
        try {
            app(PengajuanPdfService::class)->ensure($pengajuan);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'PDF gagal dibuat: '.$e->getMessage());
        }
        $path = Storage::disk('local')->path($pengajuan->pdf_path);
        $nama = $pengajuan->namaFile();

        return $request->boolean('unduh')
            ? response()->download($path, $nama)
            : response()->file($path, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.addslashes($nama).'"']);
    }

    /** Lihat berkas yang diunggah: jenis = sumber | lampiran */
    public function berkas(Pengajuan $pengajuan, string $jenis, ?int $index = null): BinaryFileResponse|RedirectResponse
    {
        $f = $pengajuan->lampiran_files[$index ?? 0] ?? null;
        if ($jenis === 'lampiran' && $f && Lampiran::adalahLink($f)) {
            return redirect()->away($f['url']);
        }
        $rel = $jenis === 'sumber'
            ? $pengajuan->sumber_pdf_path
            : ($pengajuan->lampiran_files[$index ?? 0]['path'] ?? null);
        abort_unless($rel && Storage::disk('local')->exists($rel), 404);

        return response()->file(Storage::disk('local')->path($rel));
    }

    // ------------------------------------------------------------------

    /** @return string[] catatan */
    private function generatePdf(Pengajuan $p): array
    {
        return app(PengajuanPdfService::class)->generate($p);
    }

    /** Field yang boleh diisi dari hasil baca PDF. */
    private const FIELD_BACA = ['tanggal', 'diperlukan_tanggal', 'permintaan_dari', 'digunakan_untuk', 'alasan_kebutuhan',
        'sumber_dana', 'bank', 'rekening_nama', 'rekening_nomor', 'rka_kode'];

    /**
     * Unggah form PDF dari pengaju → baca datanya → lanjut pilih kode RKA.
     * Satu file: ke halaman koreksi. Beberapa file: ke halaman proses sekaligus.
     */
    private function storeFromPdf(Request $request, DocumentReader $reader): RedirectResponse
    {
        $request->validate([
            'sumber_pdf' => ['required', 'array', 'min:1', 'max:30'],
            'sumber_pdf.*' => ['file', 'mimes:pdf', 'max:20480'],
            'lampiran' => Lampiran::ATURAN,
            'lampiran.*' => Lampiran::ATURAN_FILE,
            'lampiran_tautan' => Lampiran::ATURAN_LINK,
        ], [
            'sumber_pdf.required' => 'Pilih file PDF form pengajuan.',
            'sumber_pdf.*.mimes' => 'Semua file harus PDF.',
        ] + Lampiran::PESAN);
        $files = $request->file('sumber_pdf');
        $lampiran = $request->file('lampiran', []);
        $tautan = trim((string) $request->input('lampiran_tautan'));
        Lampiran::bacaLink($tautan); // cek format link sebelum form dibaca

        // Form Tunjangan Yayasan bukan FPA: arahkan ke menu Pengajuan Tunjangan.
        $tunjangan = [];
        foreach ($files as $f) {
            try {
                if (\App\Services\Tunjangan\TunjanganForm::fromFile($f->getRealPath())->adalahTunjangan()) {
                    $tunjangan[] = $f->getClientOriginalName();
                }
            } catch (Throwable) {
                // bukan masalah di sini; pembacaan FPA di bawah yang akan melapor
            }
        }
        if ($tunjangan) {
            return back()->with('error', 'File berikut adalah Form Tunjangan, bukan Form Pengajuan Dana: '.implode(', ', $tunjangan)
                .'. Unggah lewat menu Pengajuan Tunjangan.');
        }

        if (count($files) === 1) {
            [$p, $catatan] = $this->bacaPdf($files[0], $request->user()->id, $reader);
            if ($lampiran || $tautan !== '') {
                Lampiran::simpan($p, $lampiran, [], $tautan);
                $p->save();
                $catatan[] = 'Lampiran ditambahkan di belakang form.';
            }

            return redirect()->route('pengajuan.edit', $p)
                ->with('success', 'Form terbaca. Periksa datanya, pilih kode RKA, lalu simpan.')
                ->with('catatan', $catatan);
        }

        $ids = [];
        $catatanSemua = [];
        foreach ($files as $f) {
            try {
                [$p, $catatan] = $this->bacaPdf($f, $request->user()->id, $reader);
                $ids[] = $p->id;
                $catatanSemua[$p->id] = $catatan;
            } catch (Throwable $e) {
                report($e);
                $catatanSemua['gagal'][] = $f->getClientOriginalName().': '.$e->getMessage();
            }
        }

        if ($lampiran || $tautan !== '') {
            // Beberapa form sekaligus: lampiran tidak bisa ditebak milik form yang mana.
            $catatanSemua['umum'][] = 'Lampiran yang diunggah bersama beberapa form tidak digabung. Tambahkan lampiran per pengajuan di kolom "Lampiran" tiap baris di bawah.';
        }

        return redirect()->route('pengajuan.batch', ['id' => $ids])
            ->with('success', count($ids).' form terbaca. Pilih kode RKA tiap pengajuan, lalu proses sekaligus.')
            ->with('batch_catatan', $catatanSemua);
    }

    /** Halaman proses beberapa pengajuan sekaligus. */
    public function batch(Request $request): View
    {
        $ids = array_filter(array_map('intval', (array) $request->query('id', [])));
        $list = Pengajuan::with('items')->whereIn('id', $ids)->orderBy('id')->get();

        return view('pengajuan.batch', [
            'list' => $list,
            'catatan' => session('batch_catatan', []),
            'hasil' => session('batch_hasil', []),
        ]);
    }

    /** Simpan pilihan RKA tiap pengajuan lalu proses yang dicentang. */
    public function batchProses(Request $request, PengajuanProcessor $processor): RedirectResponse
    {
        $request->validate([
            'id' => ['required', 'array'],
            'id.*' => ['integer'],
            'rka_mode' => ['array'],
            'rka_mode.*' => [Rule::in(['rka', 'non_rka'])],
            'rka_kode' => ['array'],
            'rka_kode.*' => ['nullable', 'string', 'max:60'],
            'proses' => ['array'],
            'lampiran' => ['nullable', 'array'],
            'lampiran.*' => ['nullable', 'array', 'max:20'],
            'lampiran.*.*' => Lampiran::ATURAN_FILE,
            'lampiran_tautan' => ['nullable', 'array'],
            'lampiran_tautan.*' => Lampiran::ATURAN_LINK,
        ], ['lampiran.*.*.mimes' => 'Lampiran harus PDF, JPG, atau PNG.']);
        $ids = array_map('intval', $request->input('id'));
        $hasil = [];

        foreach (Pengajuan::with('items')->whereIn('id', $ids)->get() as $p) {
            $baru = $request->file("lampiran.{$p->id}") ?? [];
            // Di halaman proses sekaligus beberapa link dipisah titik koma.
            $tautan = str_replace(';', "\n", trim((string) $request->input("lampiran_tautan.{$p->id}")));
            if ($baru || $tautan !== '') {
                // Lampiran per baris: digabung di belakang form (PDF yang sudah ada dibuat ulang).
                Lampiran::simpan($p, $baru, [], $tautan, "lampiran_tautan.{$p->id}");
                $p->save();
                if ($p->isProcessed()) {
                    try {
                        $this->generatePdf($p);
                        $hasil[$p->id] = ['ok' => true, 'pesan' => 'Lampiran ditambahkan; PDF dibuat ulang.'];
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            }
            if ($p->isProcessed()) {
                $hasil[$p->id] ??= ['ok' => true, 'pesan' => 'Sudah diproses ('.$p->nomor.').'];

                continue;
            }
            if (! $p->processed_rka_at) {
                $mode = $p->sumber_dana === 'Titipan' ? 'non_rka' : $request->input("rka_mode.{$p->id}", 'rka');
                $kode = trim((string) $request->input("rka_kode.{$p->id}", ''));
                $berubah = [$p->rka_mode, $p->rka_kode] !== [$mode, $mode === 'non_rka' ? null : ($kode ?: null)];
                $p->rka_mode = $mode;
                $p->rka_kode = $mode === 'non_rka' ? null : ($kode ?: null);
                if ($berubah) {
                    $p->rka_row = null;
                    $p->rka_tab = null;
                    $p->rka_pagu = $p->rka_terpakai = $p->rka_sisa = null;
                    $p->rka_status = null;
                }
                $p->save();
            }
            if (! $request->boolean("proses.{$p->id}")) {
                $hasil[$p->id] = ['ok' => true, 'pesan' => 'Pilihan RKA disimpan, belum diproses.'];

                continue;
            }
            if ($p->rka_mode === 'rka' && ! $p->rka_kode) {
                $hasil[$p->id] = ['ok' => false, 'pesan' => 'Kode RKA belum diisi.'];

                continue;
            }
            try {
                $catatan = $processor->process($p);
                $p->refresh()->load('items');
                $catatan = array_merge($catatan, $this->generatePdf($p));
                $hasil[$p->id] = ['ok' => true, 'pesan' => 'Diproses: '.$p->nomor.($catatan ? '. '.implode(' ', $catatan) : '')];
            } catch (Throwable $e) {
                report($e);
                $hasil[$p->id] = ['ok' => false, 'pesan' => 'Gagal: '.$e->getMessage()];
            }
        }

        $berhasil = count(array_filter($hasil, fn ($h) => $h['ok']));

        return redirect()->route('pengajuan.batch', ['id' => $ids])
            ->with(count($hasil) === $berhasil ? 'success' : 'error', "{$berhasil} dari ".count($hasil).' pengajuan berhasil. Lihat hasil per baris.')
            ->with('batch_hasil', $hasil);
    }

    /**
     * Baca satu file form PDF menjadi draft pengajuan.
     *
     * @return array{0: Pengajuan, 1: string[]}
     */
    private function bacaPdf(\Illuminate\Http\UploadedFile $file, int $userId, DocumentReader $reader): array
    {
        $catatan = [];
        $p = DB::transaction(function () use ($file, $userId, $reader, &$catatan) {
            $p = Pengajuan::create([
                'user_id' => $userId,
                'mode' => 'dari_pdf',
                'tanggal' => Carbon::today(),
                'diperlukan_tanggal' => Carbon::tomorrow(),
                'permintaan_dari' => 'SMP SMK',
                'digunakan_untuk' => '',
                'sumber_dana' => 'SPP',
                'bank' => '',
                'rekening_nama' => '',
                'rekening_nomor' => '',
                'rka_mode' => 'rka',
                'ttd_ketiga' => 'auto',
            ]);
            $p->sumber_pdf_path = $file->storeAs("pengajuan/{$p->id}/sumber", 'form-asli.pdf', 'local');

            $data = $reader->read(Storage::disk('local')->path($p->sumber_pdf_path), 'form_pengajuan');
            $catatan = $data['_warnings'] ?? [];
            $p->fill(Arr::only($data, self::FIELD_BACA));
            if ($p->sumber_dana === 'Titipan') {
                $p->rka_mode = 'non_rka';
                $p->rka_kode = null;
            }

            $total = 0;
            foreach ($data['items'] ?? [] as $n => $i) {
                $jumlah = (int) round((float) $i['volume'] * (int) $i['harga']);
                $total += $jumlah;
                $p->items()->create(Arr::only($i, ['jenis', 'spesifikasi', 'volume', 'satuan', 'harga'])
                    + ['urutan' => $n + 1, 'jumlah' => $jumlah]);
                if (! empty($i['jumlah_form']) && $i['jumlah_form'] !== $jumlah) {
                    $catatan[] = "Rincian \"{$i['jenis']}\": jumlah di form ".Rupiah::format($i['jumlah_form'])
                        .' berbeda dengan volume × harga ('.Rupiah::format($jumlah).').';
                }
            }
            $p->total = $total;
            if (isset($data['total_form']) && $data['total_form'] !== $total) {
                $catatan[] = 'TOTAL di form '.Rupiah::format($data['total_form']).' berbeda dengan jumlah rincian '
                    .Rupiah::format($total).'. Periksa di halaman ubah.';
            }
            if (! empty($data['nomor_form'])) {
                $catatan[] = "Form ini sudah bernomor {$data['nomor_form']}; mungkin sudah pernah diproses.";
            }
            $kurang = array_keys(array_filter([
                'perihal' => $p->digunakan_untuk === '',
                'rincian' => $total === 0,
                'bank' => $p->bank === '',
                'nama rekening' => $p->rekening_nama === '',
                'nomor rekening' => $p->rekening_nomor === '',
            ]));
            if ($kurang) {
                $catatan[] = 'Belum terbaca: '.implode(', ', $kurang).'. Lengkapi di halaman ubah.';
            }
            $p->save();

            return $p;
        });

        return [$p, $catatan];
    }

    private function save(Pengajuan $p, Request $request, DocumentReader $reader): void
    {
        // Harga boleh diketik "1.420.000" atau "Rp1.420.000".
        $items = collect($request->input('items', []))
            ->map(fn ($i) => [
                'jenis' => trim((string) ($i['jenis'] ?? '')),
                'spesifikasi' => trim((string) ($i['spesifikasi'] ?? '')),
                'volume' => str_replace(',', '.', (string) ($i['volume'] ?? '1')),
                'satuan' => trim((string) ($i['satuan'] ?? '')),
                'harga' => Rupiah::parse($i['harga'] ?? 0),
            ])
            ->filter(fn ($i) => $i['jenis'] !== '' || $i['harga'] > 0)
            ->values()
            ->all();
        $request->merge(['items' => $items]);

        $data = $request->validate([
            'mode' => ['required', Rule::in(['baru', 'dari_pdf', 'uang_saku', 'reimburse', 'tagihan'])],
            'tanggal' => ['required', 'date'],
            'diperlukan_tanggal' => ['required', 'date'],
            'permintaan_dari' => ['required', 'string', 'max:100'],
            'digunakan_untuk' => ['required', 'string', 'max:200'],
            'alasan_kebutuhan' => ['nullable', 'string', 'max:500'],
            'sumber_dana' => ['required', Rule::in(config('bendahara.sumber_dana'))],
            'bank' => ['required', 'string', 'max:60'],
            'rekening_nama' => ['required', 'string', 'max:120'],
            'rekening_nomor' => ['required', 'string', 'max:60'],
            'rka_mode' => ['required', Rule::in(['rka', 'non_rka'])],
            'rka_tab' => ['nullable', 'string', 'max:40'],
            'rka_kode' => ['nullable', 'string', 'max:60'],
            'rka_row' => ['nullable', 'integer', 'min:1'],
            'ttd_ketiga' => ['required', Rule::in(['auto', 'none', 'direktur', 'kabid_sdm'])],
            'lampiran_teks' => ['nullable', 'string', 'max:255'],
            'lampiran_link' => ['nullable', 'url', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.jenis' => ['required', 'string', 'max:200'],
            'items.*.spesifikasi' => ['nullable', 'string', 'max:500'],
            'items.*.volume' => ['required', 'numeric', 'min:0'],
            'items.*.satuan' => ['nullable', 'string', 'max:40'],
            'items.*.harga' => ['required', 'integer'], // boleh minus untuk baris diskon / potongan
            'sumber_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
            'lampiran' => Lampiran::ATURAN,
            'lampiran.*' => Lampiran::ATURAN_FILE,
            'hapus_lampiran' => ['nullable', 'array'],
            'lampiran_tautan' => Lampiran::ATURAN_LINK,
        ], [
            'items.required' => 'Isi minimal satu rincian barang.',
            'items.*.jenis.required' => 'Jenis barang pada rincian wajib diisi.',
        ] + Lampiran::PESAN);

        if ($data['sumber_dana'] === 'Titipan') {
            $data['rka_mode'] = 'non_rka';
        }
        if ($data['rka_mode'] === 'non_rka') {
            $data['rka_kode'] = $data['rka_tab'] = $data['rka_row'] = null;
        }

        DB::transaction(function () use ($p, $data, $items, $request, $reader) {
            $kodeLama = [$p->rka_kode, $p->rka_row, $p->rka_mode];
            $p->fill(collect($data)->except(['items', 'sumber_pdf', 'lampiran', 'hapus_lampiran'])->all());
            $p->rka_kode = $data['rka_kode'] ? trim($data['rka_kode']) : null;
            // Pilihan RKA berubah sebelum RKA ditulis → hitungan lama dibuang.
            if (! $p->processed_rka_at && $kodeLama !== [$p->rka_kode, $p->rka_row, $p->rka_mode]) {
                $p->rka_pagu = $p->rka_terpakai = $p->rka_sisa = null;
                $p->rka_status = null;
            }
            $p->save();

            $p->items()->delete();
            $total = 0;
            foreach ($items as $n => $i) {
                $jumlah = (int) round((float) $i['volume'] * $i['harga']);
                $total += $jumlah;
                $p->items()->create($i + ['urutan' => $n + 1, 'jumlah' => $jumlah]);
            }
            $p->total = $total;

            $dir = "pengajuan/{$p->id}";
            if ($request->hasFile('sumber_pdf')) {
                if ($p->sumber_pdf_path) {
                    Storage::disk('local')->delete($p->sumber_pdf_path);
                }
                $p->sumber_pdf_path = $request->file('sumber_pdf')->storeAs($dir.'/sumber', 'form-asli.pdf', 'local');
                // Baca ulang form; hanya mengisi field yang masih kosong.
                $baca = Arr::only($reader->read(Storage::disk('local')->path($p->sumber_pdf_path), 'form_pengajuan'), self::FIELD_BACA);
                foreach ($baca as $k => $v) {
                    if (blank($p->{$k})) {
                        $p->{$k} = $v;
                    }
                }
            }

            Lampiran::simpan($p, $request->file('lampiran'), (array) $request->input('hapus_lampiran', []), $request->input('lampiran_tautan'));
            $p->save();
        });
    }
}
