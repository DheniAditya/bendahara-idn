<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LembarController;
use App\Http\Controllers\PengajuanController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\ReimburseController;
use App\Http\Controllers\TunjanganController;
use App\Http\Controllers\RkaController;
use App\Http\Controllers\SuratController;
use App\Http\Controllers\UangSakuController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'login'])->name('login');
    Route::get('/auth/google', [AuthController::class, 'redirect'])->name('auth.google');
    Route::get('/auth/google/callback', [AuthController::class, 'callback'])->name('auth.google.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', fn () => redirect()->route('dashboard'));
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/pengaturan/tanda-tangan', [PengaturanController::class, 'tandaTangan'])->name('pengaturan.ttd');
    Route::post('/pengaturan/tanda-tangan/ambil-ulang', [PengaturanController::class, 'ambilUlang'])->name('ttd.refresh');
    Route::get('/pengaturan/tanda-tangan/{key}/gambar', [PengaturanController::class, 'gambar'])->name('pengaturan.ttd.gambar');
    Route::post('/pengaturan/tanda-tangan/{key}', [PengaturanController::class, 'unggah'])->name('pengaturan.ttd.unggah');
    Route::get('/pengaturan/rekening', [PengaturanController::class, 'rekening'])->name('pengaturan.rekening');
    Route::post('/pengaturan/rekening', [PengaturanController::class, 'rekeningSimpan'])->name('pengaturan.rekening.store');
    Route::post('/pengaturan/rekening/impor', [PengaturanController::class, 'rekeningImpor'])->name('pengaturan.rekening.impor');
    Route::put('/pengaturan/rekening/{rekening}', [PengaturanController::class, 'rekeningSimpan'])->name('pengaturan.rekening.update');
    Route::delete('/pengaturan/rekening/{rekening}', [PengaturanController::class, 'rekeningHapus'])->name('pengaturan.rekening.destroy');
    Route::delete('/pengaturan/tanda-tangan/{key}', [PengaturanController::class, 'hapus'])->name('pengaturan.ttd.hapus');

    Route::get('/tunjangan/baru', [TunjanganController::class, 'create'])->name('tunjangan.create');
    Route::post('/tunjangan', [TunjanganController::class, 'store'])->name('tunjangan.store');
    Route::get('/tunjangan/{pengajuan}/ubah', [TunjanganController::class, 'edit'])->name('tunjangan.edit');
    Route::put('/tunjangan/{pengajuan}', [TunjanganController::class, 'update'])->name('tunjangan.update');
    Route::get('/reimburse/baru', [ReimburseController::class, 'create'])->name('reimburse.create');
    Route::post('/reimburse', [ReimburseController::class, 'store'])->name('reimburse.store');
    Route::post('/nota/baca', [ReimburseController::class, 'baca'])->name('nota.baca');
    Route::get('/nota-tagihan/baru', [ReimburseController::class, 'createTagihan'])->name('tagihan.create');
    Route::post('/nota-tagihan', [ReimburseController::class, 'storeTagihan'])->name('tagihan.store');

    Route::get('/pengajuan/sekaligus', [PengajuanController::class, 'batch'])->name('pengajuan.batch');
    Route::post('/pengajuan/sekaligus', [PengajuanController::class, 'batchProses'])->name('pengajuan.batch.proses');
    Route::resource('pengajuan', PengajuanController::class);
    Route::post('/pengajuan/{id}/pulihkan', [PengajuanController::class, 'pulihkan'])->whereNumber('id')->name('pengajuan.pulihkan');
    Route::post('/pengajuan/{pengajuan}/proses', [PengajuanController::class, 'proses'])->name('pengajuan.proses');
    Route::post('/pengajuan/{pengajuan}/pdf', [PengajuanController::class, 'buatPdf'])->name('pengajuan.pdf.buat');
    Route::get('/pengajuan/{pengajuan}/pdf', [PengajuanController::class, 'pdf'])->name('pengajuan.pdf');
    Route::get('/pengajuan/{pengajuan}/berkas/{jenis}/{index?}', [PengajuanController::class, 'berkas'])->name('pengajuan.berkas');

    Route::resource('surat', SuratController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
    Route::get('/surat/{surat}/pdf', [SuratController::class, 'pdf'])->name('surat.pdf');

    Route::get('/uang-saku', [UangSakuController::class, 'create'])->name('uang-saku.create');
    Route::post('/uang-saku', [UangSakuController::class, 'store'])->name('uang-saku.store');

    Route::get('/lembar/nomor-pengajuan', [LembarController::class, 'nomorPengajuan'])->name('lembar.nomor');
    Route::get('/lembar/rka', [LembarController::class, 'rka'])->name('lembar.rka');

    Route::get('/rka/cari', [RkaController::class, 'search'])->name('rka.search');
    Route::get('/rka/kode', [RkaController::class, 'kode'])->name('rka.kode');
});
