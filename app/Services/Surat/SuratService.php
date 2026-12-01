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
        $formUnggahan = $this->cocokkanUnggahan($unggahan, $catatan);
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
            'tanggal_hijriah' => trim((string) $hijriah) ?: Hijriah::format($tanggal),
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
     * Cocokkan PDF unggahan dengan nomor pengajuan: dari tulisan "Nomor :" di form,
     * atau 4 digit nomor di nama file.
     *
     * @return array<string, array{path:string, name:string}>
     */
    private function cocokkanUnggahan(array $unggahan, array &$catatan): array
    {
        $hasil = [];
        foreach ($unggahan as $f) {
            $nomor = null;
            try {
                $n = (new FormPengajuanAnalyzer(PdfLayout::fromFile($f['path'])))->nomor();
                if ($n && preg_match('~FPA/[A-Z]+/\d{4}/\d{3,5}~i', (string) $n['existing'], $m)) {
                    $nomor = strtoupper($m[0]);
                }
            } catch (Throwable) {
                // PDF tidak terbaca: coba dari nama file
            }
            // Nama file: "FPA-SLO-2026-0673 ...", atau 4 digit berawalan 0 ("... 0673.pdf"); tahun tidak dihitung.
            if (! $nomor && preg_match('~FPA\W+SLO\W+\d{4}\W+(\d{3,5})~i', $f['name'], $m)) {
                $nomor = config('bendahara.sheets.nomor_pengajuan.prefix_default').str_pad($m[1], 4, '0', STR_PAD_LEFT);
            } elseif (! $nomor && preg_match('~(?<!\d)(0\d{3})(?!\d)~', $f['name'], $m)) {
                $nomor = config('bendahara.sheets.nomor_pengajuan.prefix_default').$m[1];
            }
            if ($nomor) {
                $hasil[$nomor] = $f;
            } else {
                $catatan[] = "File \"{$f['name']}\" tidak bisa dicocokkan dengan nomor pengajuan.";
            }
        }

        return $hasil;
    }
}
