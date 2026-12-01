<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Surat Permohonan Pencairan Dana (KU.02)
        Schema::create('surats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('tanggal');
            $table->string('tanggal_hijriah');
            // [{nomor, perihal, pemohon, penerima, nominal, sumber, file_id, link, pengajuan_id}]
            $table->json('items');
            $table->unsignedBigInteger('total_spp')->default(0);
            $table->unsignedBigInteger('total_daftar_ulang')->default(0);
            $table->unsignedBigInteger('total_titipan')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->string('pdf_path')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
        });

        // Data tambahan pengajuan, mis. daftar kuitansi uang saku.
        Schema::table('pengajuans', function (Blueprint $table) {
            $table->json('meta')->nullable()->after('lampiran_files');
        });
    }

    public function down(): void
    {
        Schema::table('pengajuans', function (Blueprint $table) {
            $table->dropColumn('meta');
        });
        Schema::dropIfExists('surats');
    }
};
