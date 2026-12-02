<?php

namespace App\Http\Controllers;

use App\Models\Pengajuan;
use App\Models\Surat;
use App\Services\Surat\SuratService;
use App\Support\HijriahOnline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class SuratController extends Controller
{
    public function __construct(private SuratService $service)
    {
    }

    public function index(): View
    {
        return view('surat.index', ['list' => Surat::latest()->paginate(20)]);
    }

    public function create(Request $request): View
    {
        // Dua cara: ambil pengajuan dari website (daftar sheet) atau unggah semua form dari komputer.
        $sumber = in_array($request->query('sumber'), ['website', 'komputer'], true) ? $request->query('sumber') : null;
        if ($sumber !== 'website') {
            return view('surat.create', [
                'sumber' => $sumber,
                'baris' => [],
                'error' => null,
                'tanggal' => Carbon::today(),
                'hijriah' => HijriahOnline::ambil(Carbon::today()),
            ]);
        }

        // ?pilih=FPA/... (dari tombol "Lanjut ke surat" di baris pengajuan): hanya nomor itu yang dicentang.
        $hanya = array_filter((array) $request->query('pilih', []), 'is_string');

        $baris = [];
        $error = null;
        try {
            $baris = $this->service->barisSheet();
        } catch (Throwable $e) {
            report($e);
            $error = $e->getMessage();
        }
        $terpakai = Surat::nomorTerpakai();
        $diAplikasi = Pengajuan::whereIn('nomor', array_column($baris, 'nomor'))->get()->keyBy('nomor');
        $kecuali = config('bendahara.surat.sumber_dikecualikan', []);

        foreach ($baris as &$b) {
            $b['surat'] = $terpakai[$b['nomor']] ?? null;
            $b['pengajuan'] = $diAplikasi[$b['nomor']] ?? null;
            $b['dikecualikan'] = in_array($b['sumber'], $kecuali, true);
            // Dicentang otomatis: diproses di aplikasi, belum pernah masuk surat, bukan sumber yang dikecualikan.
            $b['pilih'] = $hanya
                ? in_array($b['nomor'], $hanya, true)
                : $b['pengajuan'] && ! $b['surat'] && ! $b['dikecualikan'];
            $b['pemohon'] = SuratService::pemohonRapi($b['pengaju']);
        }
        unset($b);

        return view('surat.create', [
            'sumber' => 'website',
            'baris' => array_reverse($baris), // terbaru di atas
            'error' => $error,
            'tanggal' => Carbon::today(),
            'hijriah' => HijriahOnline::ambil(Carbon::today()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dariKomputer = $request->input('sumber') === 'komputer';
        $data = $request->validate([
            'sumber' => ['nullable', Rule::in(['website', 'komputer'])],
            'tanggal' => ['required', 'date'],
            'tanggal_hijriah' => ['nullable', 'string', 'max:60'],
            'pilih' => [$dariKomputer ? 'nullable' : 'required', 'array'],
            'pilih.*' => ['string'],
            'pemohon' => ['nullable', 'array'],
            'forms' => [$dariKomputer ? 'required' : 'nullable', 'array'],
            'forms.*' => ['file', 'mimes:pdf', 'max:20480'],
        ], [
            'pilih.required' => 'Pilih minimal satu pengajuan.',
            'forms.required' => 'Pilih file form pengajuan (PDF) dari komputer.',
            'forms.*.mimes' => 'Semua file harus PDF.',
        ]);

        $unggahan = [];
        foreach ($request->file('forms', []) as $f) {
            $rel = $f->storeAs('surat/unggahan/'.now()->format('Ymd-His'), preg_replace('/[^A-Za-z0-9._ -]+/', '_', $f->getClientOriginalName()), 'local');
            $unggahan[] = ['path' => Storage::disk('local')->path($rel), 'name' => $f->getClientOriginalName()];
        }

        if ($dariKomputer) {
            // Pengajuan = semua form yang diunggah, dicocokkan dari "Nomor : FPA/SLO/…" di form atau nama file.
            $tidakCocok = [];
            try {
                $nomor = array_keys($this->service->cocokkanUnggahan($unggahan, $tidakCocok));
            } catch (Throwable $e) {
                report($e);

                return back()->withInput()->with('error', 'Sheet Nomor Pengajuan tidak bisa dibaca: '.$e->getMessage());
            }
            if (! $nomor) {
                return back()->withInput()->with('error', 'Tidak ada form yang cocok dengan baris di sheet Nomor Pengajuan.')
                    ->with('catatan', $tidakCocok);
            }
        } else {
            $nomor = array_values(array_unique($data['pilih']));
        }

        // Urutan lampiran: urutan nomor (naik), sama seperti di sheet.
        sort($nomor, SORT_NATURAL);
        $pilihan = array_map(fn ($n) => ['nomor' => $n, 'pemohon' => $data['pemohon'][md5($n)] ?? null], $nomor);

        try {
            [$surat, $catatan] = $this->service->buat($pilihan, Carbon::parse($data['tanggal']), $data['tanggal_hijriah'] ?? null,
                $unggahan, $request->user()->id);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Surat gagal dibuat: '.$e->getMessage());
        }

        return redirect()->route('surat.show', $surat)
            ->with('success', 'Surat dibuat. Form-form pengajuan sudah ada di folder Drive publik.');
    }

    public function show(Surat $surat): View
    {
        return view('surat.show', ['s' => $surat]);
    }

    /** Ubah tanggal Hijriah / pemohon lalu buat ulang PDF. */
    public function update(Request $request, Surat $surat): RedirectResponse
    {
        $data = $request->validate([
            'tanggal_hijriah' => ['required', 'string', 'max:60'],
            'pemohon' => ['nullable', 'array'],
        ]);
        $items = $surat->items;
        foreach ($items as $i => $it) {
            if (isset($data['pemohon'][$i]) && trim($data['pemohon'][$i]) !== '') {
                $items[$i]['pemohon'] = trim($data['pemohon'][$i]);
            }
        }
        $surat->forceFill(['tanggal_hijriah' => trim($data['tanggal_hijriah']), 'items' => $items])->save();
        try {
            $catatan = $this->service->buatPdf($surat);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'PDF gagal dibuat: '.$e->getMessage());
        }

        return back()->with('success', 'Perubahan disimpan dan PDF dibuat ulang.')->with('catatan', $catatan);
    }

    /** Tandai tahap (cair / transfer) untuk semua pengajuan aplikasi di surat ini sekaligus. */
    public function tahap(Request $request, Surat $surat): RedirectResponse
    {
        $data = $request->validate(['tahap' => ['required', Rule::in(['cair', 'transfer'])]]);
        $kolom = Pengajuan::TAHAP[$data['tahap']][0];
        $jumlah = Pengajuan::query()->whereIn('nomor', array_column($surat->items, 'nomor'))
            ->whereNull($kolom)->update([$kolom => now()]);

        return back()->with('success', "{$jumlah} pengajuan di surat ini ditandai: ".Pengajuan::TAHAP[$data['tahap']][2].'.');
    }

    public function pdf(Request $request, Surat $surat): BinaryFileResponse|RedirectResponse
    {
        if (! $surat->pdf_path || ! Storage::disk('local')->exists($surat->pdf_path)) {
            try {
                $this->service->buatPdf($surat);
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', 'PDF gagal dibuat: '.$e->getMessage());
            }
        }
        $path = Storage::disk('local')->path($surat->pdf_path);

        return $request->boolean('unduh')
            ? response()->download($path, $surat->namaFile())
            : response()->file($path, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.addslashes($surat->namaFile()).'"']);
    }

    public function destroy(Surat $surat): RedirectResponse
    {
        Storage::disk('local')->deleteDirectory("surat/{$surat->id}");
        $surat->delete();

        return redirect()->route('surat.index')->with('success', 'Surat dihapus dari aplikasi (file di Drive tidak dihapus).');
    }
}
