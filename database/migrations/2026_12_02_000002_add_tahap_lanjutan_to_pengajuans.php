<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuans', function (Blueprint $table) {
            // Tahap setelah surat: dana cair dari yayasan → ditransfer ke penerima → LPJ masuk → selesai.
            $table->timestamp('cair_at')->nullable()->after('pdf_generated_at');
            $table->timestamp('transfer_at')->nullable()->after('cair_at');
            $table->timestamp('lpj_at')->nullable()->after('transfer_at');
            $table->timestamp('selesai_at')->nullable()->after('lpj_at');
            $table->softDeletes(); // hapus bisa dibatalkan
        });
    }

    public function down(): void
    {
        Schema::table('pengajuans', function (Blueprint $table) {
            $table->dropColumn(['cair_at', 'transfer_at', 'lpj_at', 'selesai_at', 'deleted_at']);
        });
    }
};
