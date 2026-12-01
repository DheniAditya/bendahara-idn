<?php

namespace App\Providers;

use App\Contracts\DocumentReader;
use App\Models\Rekening;
use App\Services\Beranda\Antrean;
use App\Services\DocumentReader\PdfFormReader;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Form pengajuan PDF dibaca dari teks & garis tabelnya. Nanti bisa diganti
        // implementasi lain (mis. ClaudeDocumentReader) tanpa mengubah controller.
        $this->app->bind(DocumentReader::class, PdfFormReader::class);
        $this->app->scoped(Antrean::class);
    }

    public function boot(): void
    {
        // Angka antrean di menu samping, Beranda, dan status di tabel pengajuan.
        View::composer(['layouts.app', 'dashboard', 'pengajuan._table', 'pengajuan._tabs', 'pengajuan._tahap', 'uang-saku.create'], function ($view) {
            $view->with('antrean', $this->app->make(Antrean::class));
        });
        View::composer('pengajuan._data', function ($view) {
            // Aman bila migrasi tabel rekenings belum dijalankan.
            $view->with('rekeningTujuan', Schema::hasTable('rekenings') ? Rekening::query()->orderBy('nama')->get() : collect());
        });
    }
}
