<?php

namespace App\Services\Surat;

use App\Models\Pengajuan;
use App\Models\Surat;
use App\Services\Google\DriveService;
use App\Services\Pdf\PdfLayout;
use App\Services\Pengajuan\FormPengajuanAnalyzer;
use App\Services\Pengajuan\NomorPengajuanRepository;
use App\Services\Pengajuan\PengajuanPdfService;
use App\Support\Hijriah;
use App\Support\Rupiah;
use DateTimeInterface;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Menyusun Surat Permohonan Pencairan Dana dari baris sheet Nomor Pengajuan:
 * mencari PDF form tiap pengajuan, mengunggahnya ke folder Drive publik,
 * menjumlahkan per sumber dana, lalu membuat PDF surat.
 */
class SuratService
{
    public function __construct(
        private NomorPengajuanRepository $nomor,
        private DriveService $drive,
        private PengajuanPdfService $pengajuanPdf,
        private SuratPdf $suratPdf,
    ) {
    }

    /**
     * Baris sheet yang punya nomor, urut naik, dibatasi N terakhir.
     *
     * @return array<int, array{row:int, tanggal:string, nomor:string, perihal:string, pengaju:string, rekening:string, nominal:int, sumber:string, lpj:string}>
     */
    public function barisSheet(?int $batas = null): array
    {
        $batas ??= (int) config('bendahara.surat.baris_ditampilkan', 80);
        $hasil = [];
        foreach ($this->nomor->values() as $i => $r) {
            $nomor = trim((string) ($r[1] ?? ''));
            if ($i === 0 || ! preg_match('~^FPA/~i', $nomor)) {
                continue;
            }
            $hasil[] = [
                'row' => $i + 1,
                'tanggal' => trim((string) ($r[0] ?? '')),
                'nomor' => $nomor,
                'perihal' => trim((string) ($r[2] ?? '')),
                'pengaju' => trim((string) ($r[3] ?? '')),
                'rekening' => trim((string) ($r[4] ?? '')),
                'nominal' => Rupiah::parse($r[5] ?? ''),
                'sumber' => trim((string) ($r[6] ?? '')),
                'lpj' => trim((string) ($r[7] ?? '')),
            ];
        }

        return array_slice($hasil, -$batas);
    }

    /**
     * Pemohon untuk lampiran: kolom Pengaju tanpa gelar; nama vendor dirapikan
     * ("IDN EDU WISATA PT" → "PT IDN Edu Wisata").
     */
    public static function pemohonRapi(string $nama): string
    {
        $nama = trim(preg_replace('/\s+/', ' ', $nama));
        if ($nama === '') {
            return '';
        }
        if (preg_match('/^(.*?)[\s,]+(PT|CV|Tbk)\.?$/i', $nama, $m)) {
            return strtoupper($m[2]).' '.self::judulVendor($m[1]);
        }
        if (preg_match('/^(PT|CV)\.?\s+(.*)$/i', $nama, $m)) {
            return strtoupper($m[1]).' '.self::judulVendor($m[2]);
        }
        // Gelar di belakang koma dibuang: "Ade Setiawan, S.Pd" → "Ade Setiawan"
        return trim(explode(',', $nama)[0]);
    }

    private static function judulVendor(string $s): string
    {
        // Singkatan yang tetap huruf besar.
        $singkatan = ['IDN', 'PT', 'CV', 'UD', 'TK', 'SD', 'SMP', 'SMA', 'SMK', 'BSI', 'BRI', 'BCA', 'BNI', 'BTN', 'IT', 'ATK', 'UMKM'];

        return implode(' ', array_map(
            fn ($k) => in_array(mb_strtoupper($k), $singkatan, true) ? mb_strtoupper($k) : mb_convert_case(mb_strtolower($k), MB_CASE_TITLE),
            preg_split('/\s+/', trim($s)),
        ));
    }

    /**
     * @param  array<int, array{nomor:string, pemohon:?string}>  $pilihan  urutan = urutan lampiran
     * @param  array<int, array{path:string, name:string}>  $unggahan  form PDF yang diunggah (path absolut)
     * @return array{0:Surat, 1:string[]} surat & catatan
     */
    public function buat(array $pilihan, DateTimeInterface $tanggal, ?string $hijriah, array $unggahan, ?int $userId): array
    {
        $catatan = [];
        $sheet = [];
        foreach ($this->barisSheet(5000) as $b) {
            $sheet[$b['nomor']] = $b;
        }
        $formUnggahan = $this->cocokkanUnggahan($unggahan, $catatan, array_values($sheet));
        $folder = config('bendahara.drive.folder_form_publik');
        $kecuali = config('bendahara.surat.sumber_dikecualikan', []);

        $items = [];
        foreach ($pilihan as $pil) {
            $b = $sheet[$pil['nomor']] ?? null;
            if (! $b) {
                $catatan[] = "{$pil['nomor']} tidak ditemukan di sheet Nomor Pengajuan; dilewati.";

                continue;
            }
            if (in_array($b['sumber'], $kecuali, true)) {
                $catatan[] = "{$b['nomor']} bersumber {$b['sumber']}, tidak lewat surat permohonan pencairan; dilewati.";

                continue;
            }

            $item = [
                'nomor' => $b['nomor'],
                'perihal' => $b['perihal'],
                'pemohon' => trim((string) ($pil['pemohon'] ?? '')) ?: self::pemohonRapi($b['pengaju']),
                'penerima' => $b['rekening'],
                'nominal' => $b['nominal'],
                'sumber' => $b['sumber'],
                'file_id' => null,
                'link' => null,
                'pengajuan_id' => null,
            ];

            [$path, $nama, $pengajuan] = $this->sumberForm($b, $formUnggahan, $catatan);
            if ($pengajuan) {
                $item['pengajuan_id'] = $pengajuan->id;
                if ($pengajuan->total !== $b['nominal']) {
                    $catatan[] = "{$b['nomor']}: nominal di sheet ".Rupiah::format($b['nominal']).' berbeda dengan form '.Rupiah::format($pengajuan->total).'.';
                }
                if ($pengajuan->rka_status === 'melebihi') {
                    $catatan[] = "{$b['nomor']} melebihi RKA.";
                }
            }

            try {
                if ($path) {
                    $up = $this->drive->ensureInFolder($folder, $nama, $path);
                    $item['file_id'] = $up['id'];
                    $item['link'] = $up['link'];
                } elseif ($ada = $this->drive->findInFolder($folder, 'Form Pengajuan Solo - '.$b['perihal'].'.pdf')) {
                    $item['file_id'] = $ada['id'];
                    $item['link'] = DriveService::viewLink($ada['id']);
                } else {
                    $catatan[] = "{$b['nomor']} ({$b['perihal']}): form PDF tidak ditemukan; link dikosongkan. Unggah form-nya lalu buat ulang surat.";
                }
            } catch (Throwable $e) {
                report($e);
                $catatan[] = "{$b['nomor']}: gagal mengunggah form ke Drive ({$e->getMessage()}).";
            }
            $items[] = $item;
        }

        $total = fn (string $sumber) => array_sum(array_map(fn ($i) => $i['sumber'] === $sumber ? $i['nominal'] : 0, $items));
        $lain = array_unique(array_filter(array_column($items, 'sumber'), fn ($s) => ! in_array($s, ['SPP', 'Daftar Ulang', 'Titipan'], true)));
        if ($lain) {
            $catatan[] = 'Sumber dana di luar SPP/Daftar Ulang/Titipan ('.implode(', ', $lain).') ikut TOTAL tetapi tidak punya baris ringkasan sendiri.';
        }

        $surat = Surat::create([
            'user_id' => $userId,
            'tanggal' => $tanggal,
            'tanggal_hijriah' => trim((string) $hijriah) ?: \App\Support\HijriahOnline::format($tanggal),
            'items' => $items,
            'total_spp' => $total('SPP'),
            'total_daftar_ulang' => $total('Daftar Ulang'),
            'total_titipan' => $total('Titipan'),
            'total' => array_sum(array_column($items, 'nominal')),
        ]);
        $catatan = array_merge($catatan, $this->buatPdf($surat));
        $surat->forceFill(['catatan' => $catatan ? implode("\n", $catatan) : null])->save();

        return [$surat, $catatan];
    }

    /** @return string[] catatan */
    public function buatPdf(Surat $surat): array
    {
        $rel = $this->suratPdf->generate($surat);
        if ($surat->pdf_path && $surat->pdf_path !== $rel) {
            Storage::disk('local')->delete($surat->pdf_path);
        }
        $surat->forceFill(['pdf_path' => $rel])->save();

        return $this->suratPdf->warnings;
    }

    /**
     * PDF form untuk satu baris: unggahan → pengajuan di aplikasi → (null: cari di Drive).
     *
     * @return array{0:?string, 1:?string, 2:?Pengajuan} path absolut, nama file Drive, pengajuan
     */
    private function sumberForm(array $b, array $formUnggahan, array &$catatan): array
    {
        $pengajuan = Pengajuan::where('nomor', $b['nomor'])->latest()->first();
        if (isset($formUnggahan[$b['nomor']])) {
            $f = $formUnggahan[$b['nomor']];

            return [$f['path'], $f['name'], $pengajuan];
        }
        if ($pengajuan) {
            try {
                return [$this->pengajuanPdf->ensure($pengajuan), $pengajuan->namaFile(), $pengajuan];
            } catch (Throwable $e) {
                report($e);
                $catatan[] = "{$b['nomor']}: PDF pengajuan di aplikasi gagal dibuat ({$e->getMessage()}).";
            }
        }

        return [null, null, $pengajuan];
    }

    /**
     * Cocokkan PDF unggahan dengan baris sheet Nomor Pengajuan, berurutan:
     * 1. tulisan "Nomor : FPA/SLO/…" di form;
     * 2. nomor di nama file ("FPA-SLO-2026-0673 …" atau "… 0673.pdf");
     * 3. file yang pernah diunggah di aplikasi (nama file asli / nama file hasil);
     * 4. Form Tunjangan (tanpa nomor): nomor rekening + nominal / nama pemohon;
     * 5. perihal di nama file ("Form Pengajuan Solo - <perihal>.pdf");
     * 6. perihal yang tertulis di dalam PDF.
     * Bila beberapa baris cocok, dipilih yang belum masuk surat dan paling baru.
     *
     * @param  array<int, array>|null  $sheet  baris dari barisSheet(); null = dibaca sendiri
     * @return array<string, array{path:string, name:string}>
     */
    public function cocokkanUnggahan(array $unggahan, array &$catatan, ?array $sheet = null): array
    {
        $sheet ??= $this->barisSheet(5000);
        $perNomor = [];
        foreach ($sheet as $b) {
            $perNomor[$b['nomor']] = $b;
        }
        $terpakai = Surat::nomorTerpakai();
        $prefix = config('bendahara.sheets.nomor_pengajuan.prefix_default');
        $hasil = [];

        foreach ($unggahan as $f) {
            $nomor = null;
            $cara = null;
            $ada = fn (?string $n) => $n && isset($perNomor[$n]) && ! isset($hasil[$n]);

            // 1. "Nomor :" di form
            try {
                $n = (new FormPengajuanAnalyzer(PdfLayout::fromFile($f['path'])))->nomor();
                if ($n && preg_match('~FPA/[A-Z]+/\d{4}/\d{3,5}~i', (string) $n['existing'], $m) && $ada(strtoupper($m[0]))) {
                    $nomor = strtoupper($m[0]);
                }
            } catch (Throwable) {
                // PDF tidak terbaca: lanjut cara lain
            }
            $teks = $nomor ? null : self::teksPdf($f['path']);
            if (! $nomor && $teks && preg_match('~FPA/[A-Z]+/\d{4}/\d{3,5}~i', $teks, $m) && $ada(strtoupper($m[0]))) {
                $nomor = strtoupper($m[0]);
            }

            // 2. nomor di nama file; tahun tidak dihitung
            if (! $nomor && preg_match('~FPA\W+SLO\W+\d{4}\W+(\d{3,5})~i', $f['name'], $m) && $ada($prefix.str_pad($m[1], 4, '0', STR_PAD_LEFT))) {
                $nomor = $prefix.str_pad($m[1], 4, '0', STR_PAD_LEFT);
            } elseif (! $nomor && preg_match('~(?<!\d)(0\d{3})(?!\d)~', $f['name'], $m) && $ada($prefix.$m[1])) {
                $nomor = $prefix.$m[1];
            }

            // 3. file yang sama pernah diproses di aplikasi
            if (! $nomor) {
                foreach (Pengajuan::query()->whereNotNull('nomor')->latest()->limit(500)->get() as $p) {
                    if (($p->meta['nama_asli'] ?? null) === $f['name'] || $p->namaFile() === $f['name']) {
                        if ($ada($p->nomor)) {
                            $nomor = $p->nomor;
                            $cara = 'nama file sama dengan pengajuan di aplikasi';
                        }
                        break;
                    }
                }
            }

            // 4. Form Tunjangan: tidak bernomor → rekening + nominal / nama
            if (! $nomor) {
                try {
                    $t = \App\Services\Tunjangan\TunjanganForm::fromFile($f['path']);
                    if ($t->adalahTunjangan()) {
                        $d = $t->data();
                        $rek = preg_replace('/\D/', '', $d['rekening_nomor']);
                        $nama = self::normal($d['nama']);
                        $kandidat = array_filter($sheet, function ($b) use ($rek, $nama, $hasil) {
                            if (isset($hasil[$b['nomor']])) {
                                return false;
                            }
                            $rekCocok = $rek !== '' && str_contains(preg_replace('/\D/', '', $b['rekening']), $rek);
                            $namaCocok = $nama !== '' && str_contains(self::normal($b['perihal'].' '.$b['rekening']), $nama);

                            return $rekCocok || ($namaCocok && str_contains(self::normal($b['perihal']), 'tunjangan'));
                        });
                        // Utamakan yang nominalnya sama dengan nominal disetujui.
                        $samaNominal = array_filter($kandidat, fn ($b) => $d['nominal'] && $b['nominal'] === $d['nominal']);
                        $nomor = $this->terbaik($samaNominal ?: $kandidat, $terpakai);
                        $cara = $nomor ? 'Form Tunjangan: rekening / nama pemohon'.($samaNominal ? ' + nominal' : '') : null;
                    }
                } catch (Throwable) {
                    // bukan form tunjangan yang terbaca
                }
            }

            // 5. perihal di nama file
            if (! $nomor) {
                $judul = self::normal(preg_replace(['/\.pdf$/i', '/^\s*form\s+pengajuan(\s+solo)?\s*-?\s*/i'], '', $f['name']));
                if (mb_strlen($judul) >= 5) {
                    $sama = array_filter($sheet, fn ($b) => ! isset($hasil[$b['nomor']]) && self::normal($b['perihal']) === $judul);
                    $nomor = $this->terbaik($sama, $terpakai);
                    $cara = $nomor ? 'perihal di nama file' : null;
                }
            }

            // 6. perihal tertulis di dalam PDF (perihal terpanjang yang muncul)
            if (! $nomor && ($teks ??= self::teksPdf($f['path']))) {
                $isi = self::normal($teks);
                $muncul = array_filter($sheet, fn ($b) => ! isset($hasil[$b['nomor']])
                    && mb_strlen(self::normal($b['perihal'])) >= 10 && str_contains($isi, self::normal($b['perihal'])));
                if ($muncul) {
                    $terpanjang = max(array_map(fn ($b) => mb_strlen(self::normal($b['perihal'])), $muncul));
                    $muncul = array_filter($muncul, fn ($b) => mb_strlen(self::normal($b['perihal'])) === $terpanjang);
                    $nomor = $this->terbaik($muncul, $terpakai);
                    $cara = $nomor ? 'perihal di dalam form' : null;
                }
            }

            if ($nomor) {
                $hasil[$nomor] = $f;
                if ($cara) {
                    $b = $perNomor[$nomor];
                    $catatan[] = "File \"{$f['name']}\" dicocokkan ke {$nomor} ({$b['perihal']}, ".Rupiah::format($b['nominal'])."), lewat {$cara}. Periksa bila keliru.";
                }
            } else {
                $catatan[] = "File \"{$f['name']}\" tidak bisa dicocokkan dengan baris mana pun di sheet Nomor Pengajuan.";
            }
        }

        return $hasil;
    }

    /** Dari beberapa baris yang cocok: utamakan yang belum masuk surat, lalu nomor terbesar. */
    private function terbaik(array $baris, array $terpakai): ?string
    {
        if (! $baris) {
            return null;
        }
        $belum = array_filter($baris, fn ($b) => ! isset($terpakai[$b['nomor']]));
        $pilih = array_column($belum ?: $baris, 'nomor');
        usort($pilih, fn ($a, $b) => strnatcmp($b, $a));

        return $pilih[0];
    }

    private static function normal(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($s)));
    }

    private static function teksPdf(string $path): ?string
    {
        try {
            return (new \Smalot\PdfParser\Parser())->parseFile($path)->getText();
        } catch (Throwable) {
            return null;
        }
    }
}
