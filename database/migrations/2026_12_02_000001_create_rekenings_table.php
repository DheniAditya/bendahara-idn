<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Daftar rekening tujuan yang sering dipakai (Pengaturan › Rekening Tujuan).
        Schema::create('rekenings', function (Blueprint $table) {
            $table->id();
            $table->string('bank', 50);
            $table->string('nomor', 60);
            $table->string('nama');
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('rekenings')->insert([
            ['bank' => 'BSI', 'nomor' => '7202954884', 'nama' => 'Deni Aditya Warman', 'keterangan' => 'Bendahara', 'created_at' => $now, 'updated_at' => $now],
            ['bank' => 'BCA', 'nomor' => '(014) 5726259221', 'nama' => 'IDN EDU WISATA PT', 'keterangan' => 'Katering', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('rekenings');
    }
};
