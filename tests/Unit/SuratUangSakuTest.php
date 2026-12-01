<?php

namespace Tests\Unit;

use App\Services\Surat\SuratPdf;
use App\Services\Surat\SuratService;
use App\Services\UangSaku\KuitansiParser;
use App\Support\Hijriah;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class SuratUangSakuTest extends TestCase
{
    private const ACUAN = ['masehi' => '2026-11-12', 'hijriah' => [1, 6, 1448]];

    public function test_hijriah_sesuai_template(): void
    {
        // Template surat: 27 November 2026 / 16 Jumadil Akhir 1448 H
        $this->assertSame('16 Jumadil Akhir 1448 H', Hijriah::format(new DateTimeImmutable('2026-11-27'), self::ACUAN));
        $this->assertSame('1 Jumadil Akhir 1448 H', Hijriah::format(new DateTimeImmutable('2026-11-12'), self::ACUAN));
        // Kalender tabular (tanpa ekstensi intl, seperti di XAMPP) juga cocok dengan acuan.
        $this->assertSame([16, 6, 1448], Hijriah::tabular(new DateTimeImmutable('2026-11-27')));
    }

    public function test_baca_kuitansi(): void
    {
        $teks = "Yayasan IDN\nKuitansi : 001-10-26-0197 Tgl:2026-10-14 Jam:10:21:54\nNo Rekening:00110102235\n"
            ."Kode Produk:SIMPANAN WAJIB\nNama :Aulia Nur Adestrio\nUnit :SOLO\nJumlah :RP.500.000\n"
            ."Terbilang :Lima Ratus Ribu Rupiah\nKeterangan :Pengambilan Simpanan Tunai No Rek 00110102235 - a.n Aulia Nur Adestrio\n";
        $k = KuitansiParser::parseText($teks);
        $this->assertSame('001-10-26-0197', $k['nomor']);
        $this->assertSame('2026-10-14', $k['tanggal']);
        $this->assertSame('Aulia Nur Adestrio', $k['nama']);
        $this->assertSame(500000, $k['jumlah']);
        $this->assertSame('SIMPANAN WAJIB', $k['kode_produk']);
        $this->assertSame('pengambilan', $k['jenis']);
        $this->assertSame('setoran', KuitansiParser::parseText(str_replace('Pengambilan Simpanan Tunai', 'Setoran Simpanan via Makara', $teks))['jenis']);
        $this->assertSame(null, KuitansiParser::parseText('bukan kuitansi'));
    }

    public function test_nama_pendek(): void
    {
        $this->assertSame('Aulia Nur', KuitansiParser::namaPendek('Aulia Nur Adestrio'));
        $this->assertSame('Hideaki Isdianto', KuitansiParser::namaPendek('Muhammad Hideaki Isdianto'));
        $this->assertSame('Fadil Akbar', KuitansiParser::namaPendek('M. Fadil Akbar Pratama'));
        $this->assertSame('Irfan Muhammad', KuitansiParser::namaPendek('Irfan Muhammad Noor Wahyu'));
        $this->assertSame('Raeshya Pramatya', KuitansiParser::namaPendek('RAESHYA PRAMATYA WARDJAYA'));
        $this->assertSame('Usamah', KuitansiParser::namaPendek('Usamah'));
    }

    public function test_pemohon_dan_format_surat(): void
    {
        $this->assertSame('PT IDN Edu Wisata', SuratService::pemohonRapi('IDN EDU WISATA PT'));
        $this->assertSame('Ade Setiawan', SuratService::pemohonRapi('Ade Setiawan, S.Pd'));
        $this->assertSame('M. Ali Hussen', SuratService::pemohonRapi('M. Ali Hussen'));
        $this->assertSame('Rp58.869.000 ,-', SuratPdf::rp(58869000));
        $this->assertSame('Rp 0,-', SuratPdf::rp(0));
        $this->assertSame("FPA/SLO/2026\n/0673", SuratPdf::nomorDuaBaris('FPA/SLO/2026/0673'));
    }
}
