# Bendahara IDN Solo

Aplikasi lokal (Laravel 12 + SQLite) untuk pekerjaan bendahara IDN Boarding School Solo.
Dijalankan di laptop dengan `php artisan serve`, terhubung ke Google Sheets/Drive memakai login Google (OAuth).

| Tahap | Modul | Status |
|---|---|---|
| 1 | Kerangka, login Google, **Pengajuan** (nomor FPA, RKA, form PDF) | ✅ |
| 2 | Surat Permohonan Pencairan Dana (KU.02) | menyusul |
| 3 | Uang Saku | menyusul |

## Kebutuhan

- PHP 8.2+ dengan ekstensi `pdo_sqlite`, `gd`, `mbstring`, `curl`, `openssl`, `zip`, `fileinfo`
  (Windows: Laragon/XAMPP sudah menyertakan; pastikan `extension=gd`, `pdo_sqlite`, `zip` aktif di `php.ini`).
- [Composer](https://getcomposer.org/)

## Pemasangan

```bash
git clone https://github.com/DheniAditya/bendahara-idn.git
cd bendahara-idn
composer install
composer run setup      # salin .env, buat database.sqlite, APP_KEY, migrasi
```

Lalu isi `GOOGLE_CLIENT_ID` dan `GOOGLE_CLIENT_SECRET` di `.env` (langkah di bawah) dan jalankan:

```bash
php artisan serve
```

Buka http://localhost:8000 dan masuk dengan `adminunitsolo@idn.sch.id`.

## Membuat OAuth Client Google (sekali saja)

1. Buka https://console.cloud.google.com/ dengan akun `adminunitsolo@idn.sch.id`, buat project baru (mis. "Bendahara IDN Solo").
2. **APIs & Services → Library**: aktifkan **Google Sheets API** dan **Google Drive API**.
3. **APIs & Services → OAuth consent screen**: pilih tipe **Internal** (hanya akun idn.sch.id), isi nama aplikasi dan email.
   Tambahkan scope `.../auth/spreadsheets` dan `.../auth/drive`.
4. **APIs & Services → Credentials → Create credentials → OAuth client ID**, tipe **Web application**.
   Authorized redirect URI: `http://localhost:8000/auth/google/callback`.
5. Salin Client ID & Client secret ke `.env`.

Refresh token disimpan terenkripsi (pakai `APP_KEY`) di `database/database.sqlite`, jadi cukup login sekali.
Jangan membagikan file `.env` dan `database.sqlite`.

## Modul Pengajuan

Alur:

1. **Buat pengajuan** (dari nol), atau **Proses form PDF masuk**: unggah PDF dari pengaju; perihal, tanggal, rincian, total,
   sumber dana, dan rekening dibaca otomatis dari teks & garis tabel PDF (tanpa AI). Data bisa dikoreksi di bagian "Koreksi data".
2. Isi perihal, rincian, rekening, sumber dana; cari & pilih **kode RKA** (tab bulan berjalan lalu bulan lalu) (baris tempat menulis bisa otomatis atau dipilih) atau tandai **Non RKA** (Titipan selalu Non RKA).
3. Simpan draft → halaman detail menampilkan **rencana**: nomor berikutnya, baris sheet, Pagu/Terpakai/Sisa, sel RKA yang akan ditulis, dan peringatan (pengajuan ganda, melebihi RKA, slot penuh).
4. **Proses** → menulis sheet *Nomor Pengajuan* (A:C dan E:G; kolom D & H tidak disentuh), menulis RKA (No/Nominal/Sisa slot I atau II, rumus Sisa), lalu membuat form PDF.
5. Unduh PDF `Form Pengajuan Solo - <Digunakan Untuk>.pdf`.
   - Form buatan aplikasi dibuat dari nol (layout sama dengan template).
   - Form dari pengaju diisi **langsung di atas PDF aslinya**: nomor, Kesesuaian Anggaran RKA, centang status,
     terbilang (bila kosong/error), dan tanda tangan pada kolom yang belum bertanda tangan. Halaman lain ikut tersalin.
     Bila form tidak bisa dibaca, aplikasi membuat ulang form dengan layout standar dan memberi catatan.

Aturan perhitungan RKA:

- Patokannya **kode RKA**, bukan baris. **Pagu** = jumlah kolom Jumlah semua baris kode itu. **Total Terpakai** = semua nominal pengajuan sebelumnya pada kode itu (semua baris & slot). **Sisa** = Pagu − Terpakai − Nilai Pengajuan.
- Slot I kosong → `=I{r}-P{r}` (gabungan: `=SUM(I{r1}:I{rN})-P{r}`); slot II → `=Q{r}-S{r}`; kasus lain memakai rumus umum `=<pagu>-<semua nominal sebelumnya>-<nominal ini>`.
- Kolom dicari dari **judul header**, bukan huruf kolom.
- Sisa negatif tetap ditulis, form dicentang **Melebihi RKA**.

Tanda tangan diambil dari folder Drive "tanda tangan" (nama file mengandung `deni`, `salim`, `syawal`/`tanjung`, `boby`),
latar putih dibuat transparan, disimpan di `storage/app/private/ttd/`. Tombol **Ambil ulang dari Drive** ada di Beranda.
Kolom tanda tangan ketiga otomatis Direktur Pendidikan bila total > Rp3.000.000, atau bisa dipilih manual (Direktur / Kepala Bidang SDM).

Lampiran (PDF/JPG/PNG) bisa digabung di belakang form. Catatan: FPDI versi gratis hanya bisa membaca PDF tanpa
kompresi xref (umumnya PDF ≤ 1.4). Bila gagal, simpan ulang PDF-nya (Print → Save as PDF) atau unggah sebagai gambar.

## Struktur

```
app/Contracts/DocumentReader.php          antarmuka pembaca dokumen (tahap 1: ManualDocumentReader)
app/Services/Google/                      OAuth client, Sheets, Drive
app/Services/Pengajuan/
  NomorPengajuanCalculator / Repository   nomor FPA, baris tujuan, cek ganda
  RkaTab / RkaCalculator / RkaRepository  baca tab RKA, hitung & tulis slot
  PengajuanProcessor                      alur proses
  FormPengajuanPdf                        PDF (TCPDF + FPDI, font Caladea)
  SignatureStore                          tanda tangan dari Drive
app/Support/                              Rupiah, Terbilang, TanggalIndonesia
config/bendahara.php                      ID file Google, penanda tangan, sumber dana
```

## Pengujian

```bash
composer test
```

## Lisensi pihak ketiga

Font Caladea (`resources/fonts`) berlisensi Apache 2.0.
