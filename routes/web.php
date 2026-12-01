<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PengajuanController;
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
    Route::post('/pengaturan/tanda-tangan', [DashboardController::class, 'refreshSignatures'])->name('ttd.refresh');

    Route::resource('pengajuan', PengajuanController::class);
    Route::post('/pengajuan/{pengajuan}/proses', [PengajuanController::class, 'proses'])->name('pengajuan.proses');
    Route::post('/pengajuan/{pengajuan}/pdf', [PengajuanController::class, 'buatPdf'])->name('pengajuan.pdf.buat');
    Route::get('/pengajuan/{pengajuan}/pdf', [PengajuanController::class, 'pdf'])->name('pengajuan.pdf');
    Route::get('/pengajuan/{pengajuan}/berkas/{jenis}/{index?}', [PengajuanController::class, 'berkas'])->name('pengajuan.berkas');

    Route::resource('surat', SuratController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
    Route::get('/surat/{surat}/pdf', [SuratController::class, 'pdf'])->name('surat.pdf');

    Route::get('/uang-saku', [UangSakuController::class, 'create'])->name('uang-saku.create');
    Route::post('/uang-saku', [UangSakuController::class, 'store'])->name('uang-saku.store');

    Route::get('/rka/cari', [RkaController::class, 'search'])->name('rka.search');
    Route::get('/rka/kode', [RkaController::class, 'kode'])->name('rka.kode');
});
