<?php

namespace App\Providers;

use App\Contracts\DocumentReader;
use App\Services\DocumentReader\ManualDocumentReader;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Tahap 1: data dokumen diinput manual. Nanti bisa diganti
        // implementasi lain (mis. ClaudeDocumentReader) tanpa mengubah controller.
        $this->app->bind(DocumentReader::class, ManualDocumentReader::class);
    }

    public function boot(): void
    {
        //
    }
}
