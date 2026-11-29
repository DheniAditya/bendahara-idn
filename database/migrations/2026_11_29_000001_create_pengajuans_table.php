<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengajuans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mode', 20)->default('baru'); // baru | dari_pdf

            // Isi form
            $table->date('tanggal');
            $table->date('diperlukan_tanggal');
            $table->string('permintaan_dari')->default('SMP SMK');
            $table->string('digunakan_untuk');
            $table->text('alasan_kebutuhan')->nullable();
            $table->string('sumber_dana', 30);
            $table->string('bank');
            $table->string('rekening_nama');
            $table->string('rekening_nomor');
            $table->unsignedBigInteger('total')->default(0);

            // RKA
            $table->string('rka_mode', 10)->default('rka'); // rka | non_rka
            $table->string('rka_tab')->nullable();
            $table->string('rka_kode')->nullable();
            $table->unsignedInteger('rka_row')->nullable(); // null = gabungan semua baris kode
            $table->bigInteger('rka_pagu')->nullable();
            $table->bigInteger('rka_terpakai')->nullable();
            $table->bigInteger('rka_sisa')->nullable();
            $table->string('rka_status', 10)->nullable(); // sesuai | melebihi | non_rka
            $table->string('rka_catatan')->nullable(); // mis. "Slot II baris 57"

            // Tanda tangan & lampiran
            $table->string('ttd_ketiga', 12)->default('auto'); // auto | none | direktur | kabid_sdm
            $table->string('lampiran_teks')->nullable();
            $table->string('lampiran_link')->nullable();
            $table->json('lampiran_files')->nullable();
            $table->string('sumber_pdf_path')->nullable();

            // Hasil proses
            $table->string('nomor')->nullable()->index();
            $table->unsignedInteger('sheet_row')->nullable();
            $table->timestamp('processed_sheet_at')->nullable();
            $table->timestamp('processed_rka_at')->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamp('pdf_generated_at')->nullable();
            $table->text('catatan_proses')->nullable();

            $table->timestamps();
        });

        Schema::create('pengajuan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('urutan')->default(1);
            $table->string('jenis');
            $table->text('spesifikasi')->nullable();
            $table->decimal('volume', 12, 2)->default(1);
            $table->string('satuan')->nullable();
            $table->unsignedBigInteger('harga')->default(0);
            $table->unsignedBigInteger('jumlah')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_items');
        Schema::dropIfExists('pengajuans');
    }
};
